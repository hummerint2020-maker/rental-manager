<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Api;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * What Maintenance needs from Expenses (AGENTS.md: Maintenance → Expenses, Documents): the account's units, the
 * units a renter holds, and an expense for a resolved request's cost (DOMAIN §14). Another account's unit is
 * never found.
 */
interface MaintenanceExpenses
{
    public function unit(string $publicId): ?ExpenseUnit;

    /**
     * @param list<int> $unitIds
     * @return array<int, ExpenseUnit> by id
     */
    public function units(array $unitIds): array;

    /** @return list<ExpenseUnit> units the renter holds under an active contract */
    public function rentedUnits(int $renterId): array;

    /**
     * Records a maintenance expense inside the caller's unit of work. A renter's share bills them on the unit's
     * active contract; invalid input throws ValidationFailed with the expense's field names.
     */
    public function record(
        string $unitPublicId,
        LocalDate $spentOn,
        Money $amount,
        string $responsibility,
        ?string $supplier,
        ?string $note
    ): ExpenseLink;

    /**
     * @param list<int> $expenseIds
     * @return array<int, ExpenseLink> by id; a deleted expense is left out
     */
    public function links(array $expenseIds): array;

    /** @return list<string> */
    public function responsibilities(): array;
}
