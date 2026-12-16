<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeZone;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\Deposit\DepositSettlement;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementLine;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementLineType;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementPlan;
use RentalManager\Modules\Billing\Domain\Deposit\SettlementStatus;
use RentalManager\Modules\Billing\Domain\Ledger\AllocationLine;
use RentalManager\Modules\Billing\Domain\Ledger\Ledger;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionDraft;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\AccountRuleSet;

/**
 * Settling a contract's deposit (PLAN T7.1, DOMAIN §12). Staff open a draft, edit its lines, and finalize it: in
 * one unit of work, with the renter's transactions and the charges involved locked, each unpaid_charge line gets
 * a `deposit_application` transaction allocated to its charge, and what is left of the deposit goes back to the
 * renter as an outgoing `refund` tied to the contract. A finalized settlement never changes; the owner corrects
 * it by reversing its transactions, which leaves it `reversed` and lets the contract be settled again.
 */
final class DepositSettlements
{
    public const REFERENCE_MAX = DepositSettlement::REFERENCE_MAX;
    public const NOTE_MAX = DepositSettlement::NOTE_MAX;
    public const REASON_MAX = DepositSettlement::REASON_MAX;
    public const LINES_MAX = DepositSettlement::LINES_MAX;
    public const DESCRIPTION_MAX = SettlementLine::DESCRIPTION_MAX;
    public const UNPAID_CHARGE = 'unpaid_charge';

    /** @return list<string> */
    public static function methods(): array
    {
        return PaymentMethod::values();
    }

    /** @return list<string> */
    public static function lineTypes(): array
    {
        return SettlementLineType::values();
    }

    /** Contracts whose deposit can be settled: not a draft, and not discarded. */
    private const SETTLEABLE = ['active', 'ended', 'terminated'];

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly DepositStore $settlements,
        private readonly DepositChains $chains,
        private readonly ChargeStore $charges,
        private readonly Ledgers $ledgers,
        private readonly Parties $parties,
        private readonly PasswordCheck $passwords,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountRules $rules,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /** Starts a draft settlement for the contract and returns its public id. */
    public function open(string $contractPublicId): string
    {
        $tenancy = $this->parties->tenancy($contractPublicId)
            ?? throw new NotFound('not_found', 'Contract not found.');
        if (!in_array($tenancy->status, self::SETTLEABLE, true)) {
            throw new DomainRuleException(
                'contract_not_settleable',
                'Only an active, ended or terminated contract has a deposit to settle.'
            );
        }
        if ($this->chains->movedTo($tenancy->contractId) !== null) {
            throw new DomainRuleException('deposit_transferred', 'This deposit moved to the renewal contract.');
        }
        return $this->work->run(function () use ($tenancy): string {
            $settlement = $this->settlements->open(
                $tenancy->contractId,
                $tenancy->renterId,
                $this->rules->current()->currency,
                $this->context->userId,
                $this->clock->now()
            );
            $this->audit->record('deposit_settlement.opened', 'deposit_settlement', $settlement->id, [], [
                'contract_id' => $tenancy->contractId,
            ]);
            return $settlement->publicId;
        });
    }

    /**
     * Replaces a draft's details and lines.
     *
     * @param list<array{type: string, description: ?string, amount: ?Money, charge_id: ?string}> $lines
     */
    public function edit(
        string $publicId,
        ?LocalDate $settledOn,
        ?string $refundMethod,
        ?string $refundReference,
        ?string $note,
        array $lines
    ): string {
        return $this->work->run(function () use (
            $publicId,
            $settledOn,
            $refundMethod,
            $refundReference,
            $note,
            $lines
        ): string {
            $settlement = $this->settlements->find($publicId, true)
                ?? throw new NotFound('not_found', 'Deposit settlement not found.');
            if ($settlement->status() !== SettlementStatus::Draft) {
                throw new Conflict('settlement_not_draft', 'A finalized deposit settlement cannot change.');
            }
            $rules = $this->rules->current();
            $errors = [];
            if ($settledOn !== null && $settledOn->compare($this->today($rules)) > 0) {
                $errors['settled_on'] = 'too_large';
            }
            $chain = $this->chains->chain($settlement->contractId);
            $built = [];
            $seen = [];
            foreach ($lines as $index => $line) {
                $key = 'lines.' . $index;
                $type = SettlementLineType::from($line['type']);
                if ($type !== SettlementLineType::UnpaidCharge) {
                    if ($line['amount'] !== null && $line['amount']->currency !== $rules->currency) {
                        $errors[$key . '.amount'] = 'currency_mismatch';
                        continue;
                    }
                    $built[] = new SettlementLine($type, $line['description'], $line['amount']);
                    continue;
                }
                $charge = $line['charge_id'] === null ? null : $this->charges->find($line['charge_id']);
                $problem = self::chargeProblem($charge, $settlement, $chain);
                if ($problem === null && isset($seen[(int) $charge?->id])) {
                    $problem = 'duplicate';
                }
                if ($problem !== null || $charge === null) {
                    $errors[$key . '.charge_id'] = $problem ?? 'not_found';
                    continue;
                }
                $seen[$charge->id] = true;
                $built[] = new SettlementLine($type, $line['description'], null, $charge->id);
            }
            if ($errors !== []) {
                ksort($errors);
                throw ValidationFailed::fields($errors);
            }
            $before = ['lines' => count($settlement->lines())];
            $settlement->edit(
                $settledOn,
                $refundMethod === null ? null : PaymentMethod::from($refundMethod),
                $refundReference,
                $note,
                $built,
                $this->clock->now()
            );
            $this->settlements->save($settlement);
            $this->audit->record('deposit_settlement.edited', 'deposit_settlement', $settlement->id, $before, [
                'lines' => count($built),
                'settled_on' => $settledOn?->value,
            ]);
            return $settlement->publicId;
        });
    }

    /** Finalizes a draft: posts its deposit applications and refund, and fixes its amounts. */
    public function finalize(string $publicId): string
    {
        // Read outside the unit of work, so that the only reads inside it before the ledger's locks are locking
        // reads and the ledger sees every allocation committed before it took them.
        $draft = $this->settlements->find($publicId)
            ?? throw new NotFound('not_found', 'Deposit settlement not found.');
        $chain = $this->chains->chain($draft->contractId);
        $depositCharges = $this->chains->depositCharges($chain);
        return $this->work->run(function () use ($publicId, $chain, $depositCharges): string {
            $settlement = $this->settlements->find($publicId, true)
                ?? throw new NotFound('not_found', 'Deposit settlement not found.');
            if ($settlement->status() !== SettlementStatus::Draft) {
                throw new Conflict('settlement_not_draft', 'This deposit settlement is already finalized.');
            }
            if ($this->chains->movedTo($settlement->contractId) !== null) {
                throw new DomainRuleException('deposit_transferred', 'This deposit moved to the renewal contract.');
            }
            $rules = $this->rules->current();
            $settledOn = $settlement->settledOn();
            if ($settledOn === null) {
                throw ValidationFailed::fields(['settled_on' => 'required']);
            }
            if ($settledOn->compare($this->today($rules)) > 0) {
                throw ValidationFailed::fields(['settled_on' => 'too_large']);
            }
            $lineCharges = [];
            foreach ($settlement->lines() as $line) {
                if ($line->chargeId !== null) {
                    $lineCharges[] = $line->chargeId;
                }
            }
            $ledger = $this->ledgers->open([], array_merge($depositCharges, $lineCharges), $settlement->renterId);
            $held = $ledger->heldDeposit($settlement->renterId, $chain, $settlement->currency);
            [$types, $owed] = $this->owed($settlement, $ledger, $chain);
            $plan = SettlementPlan::of($held, $types, $owed);
            if ($plan->refund->amount > 0 && $settlement->refundMethod() === null) {
                throw ValidationFailed::fields(['refund_method' => 'required']);
            }
            $lines = [];
            foreach ($settlement->lines() as $index => $line) {
                $applied = $plan->applied[$index];
                $transactionId = null;
                if ($line->chargeId !== null && $applied->amount > 0) {
                    $application = $this->ledgers->post($ledger, new TransactionDraft(
                        TransactionKind::DepositApplication,
                        TransactionDirection::In,
                        $settlement->renterId,
                        $settlement->contractId,
                        $applied,
                        $settledOn
                    ));
                    $ledger->allocateAll($application->id, [new AllocationLine($line->chargeId, $applied)]);
                    $transactionId = $application->id;
                }
                $lines[] = $line->settled($owed[$index], $transactionId);
            }
            $refund = null;
            if ($plan->refund->amount > 0) {
                $refund = $this->ledgers->post($ledger, new TransactionDraft(
                    TransactionKind::Refund,
                    TransactionDirection::Out,
                    $settlement->renterId,
                    $settlement->contractId,
                    $plan->refund,
                    $settledOn,
                    $settlement->refundMethod(),
                    $settlement->refundReference()
                ));
            }
            $this->ledgers->store($ledger);
            $settlement->finalize(
                $held,
                $lines,
                $plan->refund,
                $plan->shortfall,
                $refund?->id,
                $this->context->userId,
                $this->clock->now()
            );
            $this->settlements->save($settlement);
            $this->audit->record('deposit_settlement.finalized', 'deposit_settlement', $settlement->id, [
                'status' => SettlementStatus::Draft->value,
            ], [
                'status' => SettlementStatus::Finalized->value,
                'held' => $held->amount,
                'deductions' => $plan->deductions->amount,
                'refund' => $plan->refund->amount,
                'shortfall' => $plan->shortfall->amount,
                'refund_transaction_id' => $refund?->id,
            ]);
            $tenancy = $this->parties->tenancies([$settlement->contractId])[$settlement->contractId] ?? null;
            $this->events->record('deposit.settled', [
                'settlement_id' => $settlement->publicId,
                'contract_id' => $tenancy?->contractPublicId,
                'unit_id' => $tenancy?->unitPublicId,
                'renter_id' => $this->parties->byId($settlement->renterId)?->publicId,
                'renter_ref' => $settlement->renterId,
                'held' => $held->amount,
                'refund' => $plan->refund->amount,
                'shortfall' => $plan->shortfall->amount,
                'currency' => $settlement->currency,
            ]);
            return $settlement->publicId;
        });
    }

    /**
     * The owner reverses a finalized settlement, after typing their password again: each of its transactions is
     * reversed with a `reversal` transaction, the charges it paid open again, and the deposit is held as before.
     */
    public function reverse(string $publicId, string $reason, string $password): string
    {
        if ($this->settlements->find($publicId) === null) {
            throw new NotFound('not_found', 'Deposit settlement not found.');
        }
        $userId = $this->context->userId ?? throw new PermissionDenied('forbidden', 'Sign in again.');
        if (!$this->passwords->matches($userId, $password)) {
            throw new DomainRuleException('password_incorrect', 'The password is incorrect.');
        }
        return $this->work->run(function () use ($publicId, $reason, $userId): string {
            $settlement = $this->settlements->find($publicId, true)
                ?? throw new NotFound('not_found', 'Deposit settlement not found.');
            if ($settlement->status() !== SettlementStatus::Finalized) {
                throw new Conflict('settlement_not_finalized', 'Only a finalized deposit settlement can be reversed.');
            }
            $ids = $settlement->transactionIds();
            sort($ids);
            $ledger = $this->ledgers->open($ids, [], $settlement->renterId);
            $today = $this->today($this->rules->current());
            $reversals = [];
            foreach ($ids as $id) {
                $transaction = $ledger->transaction($id);
                if (!$transaction->posted()) {
                    continue;
                }
                $ledger->reverse($id);
                $reversals[] = $this->ledgers->post($ledger, new TransactionDraft(
                    TransactionKind::Reversal,
                    TransactionDirection::Out,
                    $transaction->renterId,
                    $transaction->contractId,
                    $transaction->amount,
                    $today,
                    reversesTransactionId: $transaction->id
                ))->id;
            }
            $this->ledgers->store($ledger);
            $settlement->reverse($reason, $userId, $this->clock->now());
            $this->settlements->save($settlement);
            $this->audit->record('deposit_settlement.reversed', 'deposit_settlement', $settlement->id, [
                'status' => SettlementStatus::Finalized->value,
            ], [
                'status' => SettlementStatus::Reversed->value,
                'reversal_ids' => $reversals,
            ], ['reason' => $reason]);
            $this->events->record('deposit_settlement.reversed', ['settlement_id' => $settlement->publicId]);
            return $settlement->publicId;
        });
    }

    /**
     * Why a charge cannot be an unpaid_charge line of this settlement, or null when it can: it must be an open
     * charge with money owed, of the settlement's renter and of a contract whose deposit this is, and not a deposit.
     *
     * @param list<int> $chain
     */
    public static function chargeProblem(?Charge $charge, DepositSettlement $settlement, array $chain): ?string
    {
        if (
            $charge === null || $charge->renterId !== $settlement->renterId
            || !in_array($charge->contractId, $chain, true)
        ) {
            return 'not_found';
        }
        if (
            $charge->type === ChargeType::Deposit || $charge->status() !== ChargeStatus::Open
            || $charge->remaining()->amount <= 0
        ) {
            return 'not_open';
        }
        return null;
    }

    /**
     * Each line's type and amount: its own, or what is still owed on its charge.
     *
     * @param list<int> $chain
     * @return array{list<SettlementLineType>, list<Money>}
     */
    private function owed(DepositSettlement $settlement, Ledger $ledger, array $chain): array
    {
        $loaded = [];
        foreach ($ledger->charges() as $charge) {
            $loaded[$charge->id] = $charge;
        }
        $types = [];
        $owed = [];
        $errors = [];
        foreach ($settlement->lines() as $index => $line) {
            $types[] = $line->type;
            if ($line->chargeId === null) {
                $owed[] = $line->amount ?? new Money(0, $settlement->currency);
                continue;
            }
            $charge = $loaded[$line->chargeId] ?? null;
            $problem = self::chargeProblem($charge, $settlement, $chain);
            if ($problem !== null || $charge === null) {
                $errors['lines.' . $index . '.charge_id'] = $problem ?? 'not_found';
                $owed[] = new Money(0, $settlement->currency);
                continue;
            }
            $owed[] = $charge->remaining();
        }
        if ($errors !== []) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        return [$types, $owed];
    }

    private function today(AccountRuleSet $rules): LocalDate
    {
        return $this->clock->today(new DateTimeZone($rules->timezone));
    }
}
