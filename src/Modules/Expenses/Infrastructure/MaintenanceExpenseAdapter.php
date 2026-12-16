<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Infrastructure;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ExpenseCharges;
use RentalManager\Modules\Billing\Api\PropertyUnit;
use RentalManager\Modules\Expenses\Api\ExpenseLink;
use RentalManager\Modules\Expenses\Api\ExpenseUnit;
use RentalManager\Modules\Expenses\Api\MaintenanceExpenses;
use RentalManager\Modules\Expenses\Application\ExpenseInput;
use RentalManager\Modules\Expenses\Application\Expenses;
use RentalManager\Modules\Expenses\Application\ExpenseStore;

/** Expenses' side of DOMAIN §14 for Maintenance: units through Billing, and a maintenance expense for a cost. */
final class MaintenanceExpenseAdapter implements MaintenanceExpenses
{
    public function __construct(
        private readonly ExpenseCharges $billing,
        private readonly Expenses $expenses,
        private readonly ExpenseStore $store
    ) {
    }

    public function unit(string $publicId): ?ExpenseUnit
    {
        $unit = $this->billing->unit($publicId);
        return $unit === null ? null : self::unitOf($unit);
    }

    public function units(array $unitIds): array
    {
        return array_map(self::unitOf(...), $this->billing->units($unitIds));
    }

    public function rentedUnits(int $renterId): array
    {
        return array_map(self::unitOf(...), $this->billing->rentedUnits($renterId));
    }

    public function record(
        string $unitPublicId,
        LocalDate $spentOn,
        Money $amount,
        string $responsibility,
        ?string $supplier,
        ?string $note
    ): ExpenseLink {
        $expense = $this->expenses->record(new ExpenseInput(
            $unitPublicId,
            $spentOn,
            'maintenance',
            $amount,
            $supplier,
            null,
            $note,
            $responsibility,
            null
        ));
        $details = $expense->details();
        return new ExpenseLink($expense->id, $expense->publicId, $details->amount, $details->responsibility->value);
    }

    public function links(array $expenseIds): array
    {
        $links = [];
        foreach (array_unique($expenseIds) as $id) {
            $expense = $this->store->findById($id);
            if ($expense !== null) {
                $details = $expense->details();
                $links[$id] = new ExpenseLink(
                    $expense->id,
                    $expense->publicId,
                    $details->amount,
                    $details->responsibility->value
                );
            }
        }
        return $links;
    }

    public function responsibilities(): array
    {
        return Expenses::responsibilities();
    }

    private static function unitOf(PropertyUnit $unit): ExpenseUnit
    {
        return new ExpenseUnit($unit->id, $unit->publicId, $unit->name, $unit->archived);
    }
}
