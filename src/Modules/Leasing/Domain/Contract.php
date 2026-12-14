<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Time\LocalDate;

/** A contract and its lifecycle (DOMAIN §6). Money happens in Billing; this keeps the status rules. */
final class Contract
{
    /** A current contract within this many days of its end is expiring. */
    public const EXPIRING_DAYS = 60;

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        private ContractTerms $terms,
        private ContractStatus $status,
        public readonly ?int $renewsContractId,
        private ?LocalDate $terminationDate = null,
        private ?DateTimeImmutable $activatedAt = null,
        private ?DateTimeImmutable $closedAt = null
    ) {
    }

    public function terms(): ContractTerms
    {
        return $this->terms;
    }

    public function status(): ContractStatus
    {
        return $this->status;
    }

    public function terminationDate(): ?LocalDate
    {
        return $this->terminationDate;
    }

    public function activatedAt(): ?DateTimeImmutable
    {
        return $this->activatedAt;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function effectiveEnd(): LocalDate
    {
        return $this->terms->effectiveEnd($this->terminationDate);
    }

    public function revise(ContractTerms $terms): void
    {
        $this->requireDraft();
        if ($terms->unitId !== $this->terms->unitId && $this->renewsContractId !== null) {
            throw new DomainRuleException('renewal_unit_fixed', 'A renewal stays on the unit it renews.');
        }
        $this->terms = $terms;
    }

    public function activate(DateTimeImmutable $now): void
    {
        $this->requireDraft();
        $this->status = ContractStatus::Active;
        $this->activatedAt = $now;
    }

    /** Ends an active contract early (DOMAIN §6). The day must fall inside the contract. */
    public function terminate(LocalDate $on, DateTimeImmutable $now): void
    {
        $this->requireActive();
        if ($on->compare($this->terms->startDate) < 0 || $on->compare($this->terms->endDate) > 0) {
            throw new DomainRuleException(
                'invalid_termination_date',
                'The termination day must fall between the start and end dates.',
                ['start_date' => $this->terms->startDate->value, 'end_date' => $this->terms->endDate->value]
            );
        }
        $this->status = ContractStatus::Terminated;
        $this->terminationDate = $on;
        $this->closedAt = $now;
    }

    /** Closes an active contract whose end date has passed. Money is not touched. */
    public function close(LocalDate $today, DateTimeImmutable $now): void
    {
        $this->requireActive();
        if ($this->terms->endDate->compare($today) >= 0) {
            throw new DomainRuleException('contract_not_finished', 'A contract can be closed after its end date.');
        }
        $this->status = ContractStatus::Ended;
        $this->closedAt = $now;
    }

    public function discard(DateTimeImmutable $now): void
    {
        $this->requireDraft();
        $this->status = ContractStatus::Discarded;
        $this->closedAt = $now;
    }

    /** Checks that a rent amendment from $effective can apply (DOMAIN §6): active, and the day inside the contract. */
    public function checkAmendment(LocalDate $effective): void
    {
        $this->requireActive();
        if ($effective->compare($this->terms->startDate) < 0 || $effective->compare($this->terms->endDate) > 0) {
            throw new DomainRuleException(
                'invalid_effective_date',
                'The effective date must fall between the start and end dates.',
                ['start_date' => $this->terms->startDate->value, 'end_date' => $this->terms->endDate->value]
            );
        }
    }

    public function renewable(): bool
    {
        return $this->status === ContractStatus::Active || $this->status === ContractStatus::Ended;
    }

    /**
     * The status shown to people (DOMAIN §6): an active contract is upcoming, current, expiring or expired on
     * $today; any other contract shows its stored status. Whether it was renewed is reported separately.
     */
    public function state(LocalDate $today): string
    {
        if ($this->status !== ContractStatus::Active) {
            return $this->status->value;
        }
        if ($this->terms->startDate->compare($today) > 0) {
            return 'upcoming';
        }
        if ($today->compare($this->terms->endDate) > 0) {
            return 'expired';
        }
        return $today->daysUntil($this->terms->endDate) <= self::EXPIRING_DAYS ? 'expiring' : 'current';
    }

    private function requireDraft(): void
    {
        if ($this->status !== ContractStatus::Draft) {
            throw new DomainRuleException('contract_not_draft', 'Only a draft contract can be changed this way.');
        }
    }

    private function requireActive(): void
    {
        if ($this->status !== ContractStatus::Active) {
            throw new DomainRuleException('contract_not_active', 'Only an active contract can be changed this way.');
        }
    }
}
