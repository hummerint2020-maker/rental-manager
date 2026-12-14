<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * Money a renter owes (DOMAIN §8). The paid amount is the cached sum of the charge's live allocations and is
 * changed only together with them; the status follows it. Waiving forgives only what is still owed, and only a
 * charge nothing was paid on can be cancelled.
 */
final class Charge
{
    public const REASON_MAX = 500;

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly ChargeType $type,
        private ChargeStatus $status,
        public readonly int $renterId,
        public readonly ?int $contractId,
        public readonly ?int $unitId,
        public readonly ?LocalDate $periodStart,
        private ?LocalDate $periodEnd,
        public readonly LocalDate $dueDate,
        private Money $amount,
        private Money $paid,
        public readonly int $graceDays,
        public readonly ?string $description,
        private ?Money $waived = null,
        private ?string $waiveReason = null,
        private ?DateTimeImmutable $closedAt = null
    ) {
    }

    public function status(): ChargeStatus
    {
        return $this->status;
    }

    public function amount(): Money
    {
        return $this->amount;
    }

    public function paid(): Money
    {
        return $this->paid;
    }

    public function remaining(): Money
    {
        return $this->amount->sub($this->paid);
    }

    public function periodEnd(): ?LocalDate
    {
        return $this->periodEnd;
    }

    public function waived(): ?Money
    {
        return $this->waived;
    }

    public function waiveReason(): ?string
    {
        return $this->waiveReason;
    }

    /** When the charge was waived or cancelled. */
    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function partiallyPaid(): bool
    {
        return $this->status === ChargeStatus::Open && $this->paid->amount > 0;
    }

    /**
     * What the charge looks like today (DOMAIN §8): the stored status when it is closed, otherwise overdue
     * (after the grace days), due (from the due date to the end of the grace days) or upcoming.
     */
    public function state(LocalDate $today): string
    {
        if ($this->status !== ChargeStatus::Open) {
            return $this->status->value;
        }
        $daysPastDue = $this->dueDate->daysUntil($today);
        return match (true) {
            $daysPastDue > $this->graceDays => 'overdue',
            $daysPastDue >= 0 => 'due',
            default => 'upcoming',
        };
    }

    /** Forgives the remaining amount on purpose. Deposits are never waived. */
    public function waive(string $reason, DateTimeImmutable $now): void
    {
        $reason = trim($reason);
        if ($this->type === ChargeType::Deposit) {
            throw new DomainRuleException('deposit_not_waivable', 'Deposit charges cannot be waived.');
        }
        if ($this->status !== ChargeStatus::Open || $this->remaining()->amount <= 0) {
            throw new DomainRuleException('charge_not_open', 'Only an open charge with something owed can be waived.');
        }
        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX) {
            throw new DomainRuleException('waive_reason_required', 'Waiving needs a reason of up to 500 characters.');
        }
        $this->waived = $this->remaining();
        $this->waiveReason = $reason;
        $this->status = ChargeStatus::Waived;
        $this->closedAt = $now;
    }

    /** Withdraws a charge nothing was paid on; used when a contract ends early or its rent changes. */
    public function cancel(DateTimeImmutable $now): void
    {
        if (!$this->cancellable()) {
            throw new DomainRuleException('charge_has_payments', 'Only an unpaid open charge can be cancelled.');
        }
        $this->status = ChargeStatus::Cancelled;
        $this->closedAt = $now;
    }

    public function cancellable(): bool
    {
        return $this->status === ChargeStatus::Open && $this->paid->amount === 0;
    }

    /** Ends the charge's period early with the matching smaller amount (termination's last, partial period). */
    public function shorten(LocalDate $periodEnd, Money $amount): void
    {
        $live = $this->status === ChargeStatus::Open || $this->status === ChargeStatus::Settled;
        if (!$live || $this->periodStart === null || $this->periodEnd === null) {
            throw new DomainRuleException('charge_not_open', 'Only a live charge for a period can be shortened.');
        }
        if ($periodEnd->compare($this->periodStart) < 0 || $periodEnd->compare($this->periodEnd) > 0) {
            throw new DomainRuleException('invalid_period', 'The new end must fall inside the charge\'s period.');
        }
        if ($amount->amount <= 0 || $amount->compare($this->amount) > 0) {
            throw new DomainRuleException('invalid_amount', 'A shortened charge cannot grow.');
        }
        if ($amount->compare($this->paid) < 0) {
            throw new DomainRuleException('charge_paid_beyond_period', 'More was paid than the period now costs.');
        }
        $this->periodEnd = $periodEnd;
        $this->amount = $amount;
        $this->settleIfPaid();
    }

    /** Records the new sum of live allocations (kept with them in one transaction) and settles or reopens. */
    public function recordPaid(Money $paid): void
    {
        if ($paid->amount < 0 || $paid->compare($this->amount) > 0) {
            throw new DomainRuleException('allocation_exceeds_charge', 'A charge cannot be paid beyond its amount.');
        }
        if (in_array($this->status, [ChargeStatus::Waived, ChargeStatus::Cancelled], true) && $paid->amount > 0) {
            throw new DomainRuleException('charge_closed', 'Nothing can be paid on a waived or cancelled charge.');
        }
        $this->paid = $paid;
        $this->settleIfPaid();
    }

    private function settleIfPaid(): void
    {
        if ($this->status === ChargeStatus::Open && $this->paid->compare($this->amount) === 0) {
            $this->status = ChargeStatus::Settled;
        } elseif ($this->status === ChargeStatus::Settled && $this->paid->compare($this->amount) < 0) {
            $this->status = ChargeStatus::Open;
        }
    }
}
