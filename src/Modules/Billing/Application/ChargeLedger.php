<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\Schedule\ScheduleCalculator;

/**
 * Creating, cancelling and waiving charges (DOMAIN §8). Every method runs inside the caller's unit of work, which
 * also flushes the audit entries written here.
 */
final class ChargeLedger
{
    public function __construct(
        private readonly ChargeStore $charges,
        private readonly DepositTransfers $transfers,
        private readonly AuditLog $audit,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /**
     * Creates a contract's scheduled charges. A second run for the same periods fails with 409 and creates nothing,
     * because the caller's unit of work rolls back.
     *
     * @param list<ChargeDraft> $drafts
     * @return list<Charge>
     */
    public function generate(array $drafts): array
    {
        $now = $this->clock->now();
        $created = [];
        foreach ($drafts as $draft) {
            $created[] = $this->charges->add($draft, $this->context->userId, $now);
        }
        if ($created !== []) {
            $this->audit->record('charges.generated', 'contract', (int) $created[0]->contractId, [], [
                'count' => count($created),
                'types' => array_values(array_unique(array_map(
                    static fn (Charge $charge): string => $charge->type->value,
                    $created
                ))),
            ]);
        }
        return $created;
    }

    public function add(ChargeDraft $draft): Charge
    {
        if (!$draft->type->addable()) {
            throw new DomainRuleException('charge_type_not_addable', 'This kind of charge is created by the system.');
        }
        $charge = $this->charges->add($draft, $this->context->userId, $this->clock->now());
        $this->audit->record('charge.added', 'charge', $charge->id, [], [
            'type' => $charge->type->value,
            'amount' => $charge->amount()->amount,
            'currency' => $charge->amount()->currency,
            'due_date' => $charge->dueDate->value,
        ]);
        return $charge;
    }

    /**
     * Cancels the contract's open, unpaid charges whose period starts after the given day (termination). Paid or
     * partly paid ones stay as they are. Returns the cancelled charges.
     *
     * @param list<ChargeType>|null $types null for every type with a period
     * @return list<Charge>
     */
    public function cancelFutureUnpaid(int $contractId, LocalDate $after, ?array $types = null): array
    {
        $now = $this->clock->now();
        $cancelled = [];
        foreach ($this->charges->ofContract($contractId, true) as $charge) {
            if (
                $charge->periodStart === null || $charge->periodStart->compare($after) <= 0
                || ($types !== null && !in_array($charge->type, $types, true)) || !$charge->cancellable()
            ) {
                continue;
            }
            $charge->cancel($now);
            $this->charges->save($charge, $this->context->userId, $now);
            $cancelled[] = $charge;
        }
        if ($cancelled !== []) {
            $this->audit->record('charges.cancelled', 'contract', $contractId, [], [
                'count' => count($cancelled),
                'after' => $after->value,
            ]);
        }
        return $cancelled;
    }

    /**
     * Ends the contract's rent on $on: cancels unpaid rent that starts later and shortens the period that contains
     * $on, prorating its own amount over its own days with the account rounding rule.
     *
     * @return list<Charge> the changed charges
     */
    public function endContractOn(int $contractId, LocalDate $on, ScheduleCalculator $calculator): array
    {
        $now = $this->clock->now();
        $changed = [];
        foreach ($this->charges->ofContract($contractId, true) as $charge) {
            $end = $charge->periodEnd();
            if (
                $charge->type !== ChargeType::Rent || $charge->periodStart === null || $end === null
                || in_array($charge->status(), [ChargeStatus::Cancelled, ChargeStatus::Waived], true)
                || $charge->periodStart->compare($on) > 0 || $end->compare($on) <= 0
            ) {
                continue;
            }
            $before = ['period_end' => $end->value, 'amount' => $charge->amount()->amount];
            $charge->shorten($on, $calculator->prorate($charge->amount(), $charge->periodStart, $end, $on));
            $this->charges->save($charge, $this->context->userId, $now);
            $this->audit->record('charge.shortened', 'charge', $charge->id, $before, [
                'period_end' => $on->value,
                'amount' => $charge->amount()->amount,
            ]);
            $changed[] = $charge;
        }
        return array_merge($changed, $this->cancelFutureUnpaid($contractId, $on, [ChargeType::Rent]));
    }

    public function transferDeposit(int $fromContractId, int $toContractId): void
    {
        $this->transfers->record($fromContractId, $toContractId, $this->context->userId, $this->clock->now());
        $this->audit->record('deposit.transferred', 'contract', $toContractId, [], [
            'from_contract_id' => $fromContractId,
        ]);
    }

    public function waive(string $publicId, string $reason): Charge
    {
        $charge = $this->charges->find($publicId, true) ?? throw new NotFound('not_found', 'Charge not found.');
        $before = ['status' => $charge->status()->value, 'remaining' => $charge->remaining()->amount];
        $now = $this->clock->now();
        $charge->waive($reason, $now);
        $this->charges->save($charge, $this->context->userId, $now);
        $this->audit->record('charge.waived', 'charge', $charge->id, $before, [
            'status' => ChargeStatus::Waived->value,
            'waived' => $charge->waived()?->amount,
        ], ['reason' => $charge->waiveReason()]);
        return $charge;
    }
}
