<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use DateTimeZone;
use InvalidArgumentException;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeLine;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Billing\Api\ContractChargeLinks;
use RentalManager\Modules\Billing\Api\ContractOpening;
use RentalManager\Modules\Billing\Api\ContractSchedule;
use RentalManager\Modules\Billing\Api\OpeningArrear;
use RentalManager\Modules\Billing\Api\OpeningBalances;
use RentalManager\Modules\Leasing\Domain\Amendment;
use RentalManager\Modules\Leasing\Domain\Contract;
use RentalManager\Modules\Leasing\Domain\ContractTerms;
use RentalManager\Modules\Leasing\Domain\OpeningBalance;
use RentalManager\Modules\Leasing\Domain\OpeningLine;
use RentalManager\Modules\Renters\Api\RenterRegistry;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Units\Api\UnitRegistry;

/**
 * Drafts, activation, termination, closing, discarding and renewal of contracts (DOMAIN §6, PLAN T4.3). Each call
 * is one unit of work; activation stores the contract and its charges together.
 */
final class ContractLifecycle
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly ContractStore $contracts,
        private readonly UnitRegistry $units,
        private readonly RenterRegistry $renters,
        private readonly ChargeScheduler $charges,
        private readonly OpeningStore $openings,
        private readonly OpeningBalances $openingBalances,
        private readonly AmendmentStore $amendments,
        private readonly AccountRules $rules,
        private readonly AccountContext $context,
        private readonly Clock $clock,
        private readonly EventRecorder $events
    ) {
    }

    /** @param array<string, mixed> $input unit_id and renter_id are public ids; see ContractInput for the rest */
    public function create(array $input): Contract
    {
        return $this->work->run(function () use ($input): Contract {
            $terms = $this->terms($input, null, false);
            $contract = $this->contracts->add($terms, null, $this->context->userId, $this->clock->now());
            $this->audit->record('contract.created', 'contract', $contract->id, [], $terms->toArray());
            return $contract;
        });
    }

    /** @param array<string, mixed> $changes the fields to change; the rest keep their values */
    public function update(string $publicId, array $changes): Contract
    {
        return $this->work->run(function () use ($publicId, $changes): Contract {
            $contract = $this->load($publicId, true);
            $before = $contract->terms()->toArray();
            $current = $before + [
                'unit_id' => $this->units->byIds([$contract->terms()->unitId])[$contract->terms()->unitId]->publicId
                    ?? null,
                'renter_id' => $this->renters->byId($contract->terms()->renterId)?->publicId,
            ];
            if ($contract->renewsContractId !== null) {
                unset($changes['unit_id'], $changes['renter_id']);
            }
            $merged = array_intersect_key($changes, $current) + $current;
            $terms = $this->terms($merged, $contract->renewsContractId, $contract->terms()->depositCarriedOver);
            $opening = $this->openings->of($contract->id, $terms->rent->currency);
            if ($opening !== null && $opening->errors($terms) !== []) {
                throw ValidationFailed::fields($opening->errors($terms));
            }
            $contract->revise($terms);
            $this->contracts->save($contract, $this->clock->now());
            $after = $terms->toArray();
            $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));
            if ($changed !== []) {
                $this->audit->record(
                    'contract.updated',
                    'contract',
                    $contract->id,
                    array_intersect_key($before, array_flip($changed)),
                    array_intersect_key($after, array_flip($changed))
                );
            }
            return $contract;
        });
    }

    /**
     * Activates a draft: locks the unit row, refuses an overlap, then stores the contract and its charges in the
     * same unit of work, so two activations on one unit cannot both succeed.
     */
    public function activate(string $publicId): Contract
    {
        return $this->work->run(function () use ($publicId): Contract {
            // Only locking reads may come before the unit lock: the transaction's snapshot is taken at its first
            // plain read, and the overlap check below must see a contract that another session activated while this
            // one waited for the unit (ContractActivationConcurrencyTest).
            $contract = $this->load($publicId, true);
            if ($contract->status()->value !== 'draft') {
                throw new DomainRuleException('contract_not_draft', 'Only a draft contract can be activated.');
            }
            $terms = $contract->terms();
            $unit = $this->units->lock($terms->unitId);
            $renter = $this->renters->byId($terms->renterId);
            if ($unit === null || $unit->archived) {
                throw new DomainRuleException('contract_unit_unavailable', 'The unit is archived or gone.');
            }
            if ($renter === null || $renter->archived) {
                throw new DomainRuleException('contract_renter_unavailable', 'The renter is archived or gone.');
            }
            $opening = $this->openings->of($contract->id, $terms->rent->currency);
            if ($opening !== null && $opening->errors($terms) !== []) {
                throw ValidationFailed::fields($opening->errors($terms));
            }
            $lines = $this->charges->schedule(self::schedule($terms));
            if ($this->contracts->overlaps($terms->unitId, $terms->startDate, $terms->endDate, $contract->id)) {
                throw new Conflict('contract_overlap', 'Another contract holds this unit for some of these dates.');
            }
            if ($terms->depositCarriedOver && $contract->renewsContractId !== null) {
                $this->charges->transferDeposit($contract->renewsContractId, $contract->id);
            }
            $now = $this->clock->now();
            $contract->activate($now);
            $this->contracts->save($contract, $now);
            $links = new ContractChargeLinks($contract->id, $terms->renterId, $terms->unitId, $terms->graceDays);
            $this->charges->generateForContract($links, $lines);
            if ($opening !== null) {
                $this->openingBalances->record($links, new ContractOpening(
                    $terms->trackingStartDate ?? $terms->startDate,
                    array_map(static fn (OpeningLine $line): OpeningArrear => new OpeningArrear(
                        $line->description,
                        $line->dueDate,
                        $line->amount
                    ), $opening->arrears),
                    $opening->depositHeld,
                    $opening->credit
                ));
            }
            $this->audit->record('contract.activated', 'contract', $contract->id, ['status' => 'draft'], [
                'status' => 'active',
                'charges' => count($lines),
                'opening_balance' => $opening !== null,
            ]);
            $terms = $contract->terms();
            $this->events->record('contract.activated', $this->refs($contract) + [
                'start_date' => $terms->startDate->value,
                'end_date' => $terms->endDate->value,
                'amount' => $terms->rent->amount,
                'currency' => $terms->rent->currency,
            ]);
            return $contract;
        });
    }

    /**
     * Sets the opening balance of a draft (DOMAIN §6, existing contract onboarding); activation records it. An empty
     * input removes it.
     *
     * @param array<string, mixed> $input see OpeningInput
     */
    public function setOpeningBalance(string $publicId, array $input): OpeningBalance
    {
        return $this->work->run(function () use ($publicId, $input): OpeningBalance {
            $contract = $this->load($publicId, true);
            if ($contract->status()->value !== 'draft') {
                throw new DomainRuleException('contract_not_draft', 'Only a draft contract can be changed.');
            }
            $terms = $contract->terms();
            [$opening, $errors] = OpeningInput::read($input, $terms->rent->currency);
            $errors += $opening?->errors($terms) ?? [];
            if ($errors !== [] || $opening === null) {
                throw ValidationFailed::fields($errors);
            }
            $before = $this->openings->of($contract->id, $terms->rent->currency);
            $this->openings->put($contract->id, $opening, $this->context->userId, $this->clock->now());
            $this->audit->record(
                'contract.opening_balance_set',
                'contract',
                $contract->id,
                $before?->toArray() ?? [],
                $opening->toArray()
            );
            return $opening;
        });
    }

    public function openingBalance(string $publicId): ?OpeningBalance
    {
        $contract = $this->load($publicId);
        return $this->openings->of($contract->id, $contract->terms()->rent->currency);
    }

    /** @return list<ChargeLine> the charges activation would create, without storing anything */
    public function preview(string $publicId): array
    {
        return $this->charges->schedule(self::schedule($this->load($publicId)->terms()));
    }

    /**
     * The charges that terms would create, checked like a new draft but without storing anything: the wizard's
     * schedule preview (PLAN T4.6).
     *
     * @param array<string, mixed> $input as for create()
     * @return list<ChargeLine>
     */
    public function previewTerms(array $input): array
    {
        return $this->charges->schedule(self::schedule($this->terms($input, null, false)));
    }

    public function terminate(string $publicId, string $on): Contract
    {
        try {
            $day = new LocalDate($on);
        } catch (InvalidArgumentException) {
            throw ValidationFailed::fields(['termination_date' => 'invalid']);
        }
        return $this->work->run(function () use ($publicId, $day): Contract {
            $contract = $this->load($publicId, true);
            $now = $this->clock->now();
            $contract->terminate($day, $now);
            $this->contracts->save($contract, $now);
            $changed = $this->charges->endContractOn($contract->id, $day);
            $this->audit->record('contract.terminated', 'contract', $contract->id, ['status' => 'active'], [
                'status' => 'terminated',
                'termination_date' => $day->value,
                'charges_changed' => count($changed),
            ]);
            $this->events->record('contract.terminated', $this->refs($contract) + [
                'termination_date' => $day->value,
            ]);
            return $contract;
        });
    }

    /**
     * Changes the rent of an active contract from an effective date (DOMAIN §6, amendment; MVP: rent only). Unpaid
     * rent from the first period starting on that day is charged again at the new rent; a paid or partly paid period
     * in that range refuses the amendment with amendment_paid_period.
     *
     * @param array<string, mixed> $input effective_date (YYYY-MM-DD) and rent_amount (minor units)
     */
    public function amend(string $publicId, array $input): Amendment
    {
        $errors = [];
        $effective = null;
        try {
            $effective = is_string($input['effective_date'] ?? null)
                ? new LocalDate($input['effective_date'])
                : throw new InvalidArgumentException();
        } catch (InvalidArgumentException) {
            $errors['effective_date'] = isset($input['effective_date']) ? 'invalid' : 'required';
        }
        $rent = $input['rent_amount'] ?? null;
        if (is_string($rent) && preg_match('/^-?[0-9]{1,18}$/D', $rent) === 1) {
            $rent = (int) $rent;
        }
        if (!is_int($rent)) {
            $errors['rent_amount'] = $rent === null || $rent === '' ? 'required' : 'invalid';
        } elseif ($rent <= 0) {
            $errors['rent_amount'] = 'not_positive';
        }
        if ($errors !== [] || $effective === null || !is_int($rent)) {
            throw ValidationFailed::fields($errors);
        }
        return $this->work->run(function () use ($publicId, $effective, $rent): Amendment {
            $contract = $this->load($publicId, true);
            $contract->checkAmendment($effective);
            $terms = $contract->terms();
            $newRent = new Money($rent, $terms->rent->currency);
            $created = $this->charges->amendRent(
                new ContractChargeLinks($contract->id, $terms->renterId, $terms->unitId, $terms->graceDays),
                self::schedule($terms),
                $effective,
                $newRent
            );
            $amendment = $this->amendments->add(
                $contract->id,
                $effective,
                $newRent,
                count($created),
                $this->context->userId,
                $this->clock->now()
            );
            $this->audit->record('contract.amended', 'contract', $contract->id, [], [
                'effective_date' => $effective->value,
                'rent_amount' => $rent,
                'charges_replaced' => count($created),
            ]);
            $this->events->record('contract.amended', $this->refs($contract) + [
                'effective_date' => $effective->value,
                'amount' => $rent,
                'currency' => $newRent->currency,
            ]);
            return $amendment;
        });
    }

    /** @return list<Amendment> the contract's rent amendments, oldest first */
    public function amendments(string $publicId): array
    {
        return $this->amendments->ofContract($this->load($publicId)->id);
    }

    public function close(string $publicId): Contract
    {
        return $this->work->run(function () use ($publicId): Contract {
            $contract = $this->load($publicId, true);
            $now = $this->clock->now();
            $contract->close($this->today(), $now);
            $this->contracts->save($contract, $now);
            $this->audit->record('contract.closed', 'contract', $contract->id, ['status' => 'active'], [
                'status' => 'ended',
            ]);
            $this->events->record('contract.closed', $this->refs($contract));
            return $contract;
        });
    }

    public function discard(string $publicId): Contract
    {
        return $this->work->run(function () use ($publicId): Contract {
            $contract = $this->load($publicId, true);
            $now = $this->clock->now();
            $contract->discard($now);
            $this->contracts->save($contract, $now);
            $this->audit->record('contract.discarded', 'contract', $contract->id, ['status' => 'draft'], [
                'status' => 'discarded',
            ]);
            return $contract;
        });
    }

    /**
     * Starts a renewal: a new draft on the same unit and renter that points at the contract it renews. The old
     * contract is not changed. With $keepDeposit the renewal makes no deposit charge and takes over the held one.
     *
     * @param array<string, mixed> $input the new terms; unit_id and renter_id are taken from the old contract
     */
    public function renew(string $publicId, array $input, bool $keepDeposit): Contract
    {
        return $this->work->run(function () use ($publicId, $input, $keepDeposit): Contract {
            $source = $this->load($publicId, true);
            if (!$source->renewable()) {
                throw new DomainRuleException(
                    'contract_not_renewable',
                    'Only an active or ended contract can be renewed.'
                );
            }
            if ($this->contracts->renewalOf($source->id) !== null) {
                throw new Conflict('contract_already_renewed', 'This contract already has a renewal.');
            }
            $old = $source->terms();
            $input['unit_id'] = $this->units->byIds([$old->unitId])[$old->unitId]->publicId ?? null;
            $input['renter_id'] = $this->renters->byId($old->renterId)?->publicId;
            if ($keepDeposit) {
                $input['deposit_amount'] = $old->deposit->amount;
            }
            $terms = $this->terms($input, $source->id, $keepDeposit);
            $contract = $this->contracts->add($terms, $source->id, $this->context->userId, $this->clock->now());
            $this->audit->record('contract.renewal_created', 'contract', $contract->id, [], $terms->toArray(), [
                'renews_contract_id' => $source->id,
            ]);
            $this->events->record('contract.renewal_created', $this->refs($source) + [
                'renewal_id' => $contract->publicId,
                'start_date' => $terms->startDate->value,
            ]);
            return $contract;
        });
    }

    /**
     * The public ids an event carries so the activity timeline can file it under the contract, its unit and its
     * renter, and the renter's internal id for notifications.
     *
     * @return array<string, int|string|null>
     */
    private function refs(Contract $contract): array
    {
        $terms = $contract->terms();
        return [
            'contract_id' => $contract->publicId,
            'unit_id' => ($this->units->byIds([$terms->unitId])[$terms->unitId] ?? null)?->publicId,
            'renter_id' => $this->renters->byId($terms->renterId)?->publicId,
            'renter_ref' => $terms->renterId,
        ];
    }

    public function load(string $publicId, bool $forUpdate = false): Contract
    {
        return $this->contracts->find($publicId, $forUpdate) ?? throw new NotFound('not_found', 'Contract not found.');
    }

    public function today(): LocalDate
    {
        return $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
    }

    /** @param array<string, mixed> $input */
    private function terms(array $input, ?int $renewsContractId, bool $keepDeposit): ContractTerms
    {
        $errors = [];
        $unitId = is_string($input['unit_id'] ?? null) ? $this->units->byPublicId($input['unit_id']) : null;
        $renterId = is_string($input['renter_id'] ?? null) ? $this->renters->byPublicId($input['renter_id']) : null;
        if ($unitId === null) {
            $errors['unit_id'] = isset($input['unit_id']) ? 'not_found' : 'required';
        } elseif ($unitId->archived && $renewsContractId === null) {
            $errors['unit_id'] = 'archived';
        }
        if ($renterId === null) {
            $errors['renter_id'] = isset($input['renter_id']) ? 'not_found' : 'required';
        } elseif ($renterId->archived) {
            $errors['renter_id'] = 'archived';
        }
        $rules = $this->rules->current();
        [$terms, $inputErrors] = ContractInput::read(
            $input,
            $unitId->id ?? 0,
            $renterId->id ?? 0,
            $rules->currency,
            $rules->defaultGraceDays,
            $keepDeposit
        );
        $errors += $inputErrors;
        if ($terms !== null) {
            $errors += $terms->errors();
            try {
                $this->charges->schedule(self::schedule($terms));
            } catch (ValidationFailed $invalid) {
                /** @var array{fields?: array<string, string>} $details */
                $details = $invalid->details();
                $errors += $details['fields'] ?? [];
            }
        }
        if ($errors !== [] || $terms === null) {
            throw ValidationFailed::fields($errors);
        }
        return $terms;
    }

    private static function schedule(ContractTerms $terms): ContractSchedule
    {
        return new ContractSchedule(
            $terms->startDate,
            $terms->endDate,
            $terms->rent,
            $terms->frequency,
            $terms->dueDay,
            $terms->increaseType,
            $terms->increaseValue,
            $terms->deposit,
            $terms->depositCarriedOver,
            $terms->trackingStartDate
        );
    }
}
