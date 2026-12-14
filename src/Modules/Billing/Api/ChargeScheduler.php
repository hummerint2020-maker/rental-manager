<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * Billing's entry point for the charges of a contract (PLAN T4.1). Every write runs inside the caller's unit of
 * work, so a contract and its charges are stored or rolled back together.
 */
interface ChargeScheduler
{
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

    /** @return list<ChargeRef> the contract's charges, oldest first */
    public function chargesOf(int $contractId): array;
}
