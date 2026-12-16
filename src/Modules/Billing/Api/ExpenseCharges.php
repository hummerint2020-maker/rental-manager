<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * What the Expenses module needs from Billing (DOMAIN §14): the account's units, a charge to the renter of a
 * unit's active contract, and the state of that charge. Writes run inside the caller's unit of work.
 */
interface ExpenseCharges
{
    public function unit(string $publicId): ?PropertyUnit;

    /**
     * @param list<int> $unitIds
     * @return array<int, PropertyUnit> by id; an unknown id is left out
     */
    public function units(array $unitIds): array;

    /**
     * Adds a `utility` or `maintenance` charge to the contract that is active on the unit on $on, for that
     * contract's renter. Null when no active contract covers that day.
     */
    public function chargeUnit(
        int $unitId,
        LocalDate $on,
        string $type,
        Money $amount,
        LocalDate $dueDate,
        ?string $description
    ): ?ChargeRef;

    /**
     * @param list<int> $chargeIds
     * @return array<int, ChargeRef> by id
     */
    public function charges(array $chargeIds): array;

    /**
     * Locks the charge and withdraws it while nothing is paid on it.
     *
     * @throws DomainRuleException charge_has_payments when something was paid on it or it is closed
     */
    public function cancel(int $chargeId): ChargeRef;

    /**
     * Units the renter holds under an active contract, for a renter's maintenance request.
     *
     * @return list<PropertyUnit>
     */
    public function rentedUnits(int $renterId): array;
}
