<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * Billing's entry point for the charges of a contract (PLAN T4.1). Every write runs inside the caller's unit of
 * work, so a contract and its charges are stored or rolled back together.
 */
interface ChargeScheduler
{
    /**
     * Calculates the contract's charges without storing anything: the preview, and the lines activation stores.
     *
     * @return list<ChargeLine> the deposit first, then rent in period order
     * @throws ValidationFailed validation_failed, with the wrong fields in the details
     */
    public function schedule(ContractSchedule $terms): array;

    /**
     * Creates the contract's charges from schedule lines.
     *
     * @param list<ChargeLine> $lines
     * @return list<ChargeRef>
     * @throws Conflict charge_already_exists when a line's type and period already have a live charge
     */
    public function generateForContract(ContractChargeLinks $links, array $lines): array;

    /**
     * Cancels the contract's open, unpaid charges whose period starts after $after. Paid ones stay.
     *
     * @param list<string>|null $types charge types to touch, or null for all
     * @return list<ChargeRef> the cancelled charges
     */
    public function cancelFutureUnpaid(int $contractId, LocalDate $after, ?array $types = null): array;

    /**
     * Adds one utility, maintenance, other or opening-balance charge.
     *
     * @throws DomainRuleException charge_type_not_addable for rent, deposit and late fees
     */
    public function addCharge(
        ContractChargeLinks $links,
        string $type,
        Money $amount,
        LocalDate $dueDate,
        ?string $description
    ): ChargeRef;

    /**
     * Forgives what is left of a charge, with a reason (DOMAIN §8). Deposits cannot be waived.
     *
     * @throws NotFound when the charge is not in the account
     */
    public function waive(string $chargeId, string $reason): ChargeRef;

    /**
     * Ends the contract's rent on $on (termination, DOMAIN §6): unpaid rent after that day is cancelled and the
     * period it falls in is shortened and prorated. The deposit and paid charges stay.
     *
     * @return list<ChargeRef> the charges that changed
     * @throws DomainRuleException charge_paid_beyond_period when more was paid than the shortened period costs
     */
    public function endContractOn(int $contractId, LocalDate $on): array;

    /**
     * Applies a rent amendment (DOMAIN §6): unpaid rent from the first period starting on or after $effective is
     * cancelled and charged again from $newRent, with later anniversaries raised by the contract's increase rule.
     *
     * @return list<ChargeRef> the new rent charges
     * @throws DomainRuleException amendment_paid_period when a rent charge in that range is paid or partly paid
     * @throws ValidationFailed validation_failed when the terms no longer give a schedule
     */
    public function amendRent(
        ContractChargeLinks $links,
        ContractSchedule $terms,
        LocalDate $effective,
        Money $newRent
    ): array;

    /**
     * Records that a renewal keeps the deposit of the contract it renews (DOMAIN §6, renewal).
     *
     * @throws Conflict deposit_already_transferred when that deposit already moved to another contract
     */
    public function transferDeposit(int $fromContractId, int $toContractId): void;

    /** @return list<ChargeRef> the contract's charges, oldest first */
    public function chargesOf(int $contractId): array;
}
