<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Domain;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** What staff enter for an expense. */
final class ExpenseDetails
{
    public const SUPPLIER_MAX = 190;
    public const NOTE_MAX = 1000;

    public function __construct(
        public readonly int $unitId,
        public readonly LocalDate $spentOn,
        public readonly ExpenseCategory $category,
        public readonly Money $amount,
        public readonly ?string $supplier,
        public readonly ?ExpenseMethod $method,
        public readonly ?string $note,
        public readonly Responsibility $responsibility
    ) {
    }

    /** Whether a charge billed from $before no longer matches these details. */
    public function billsDifferentlyFrom(self $before): bool
    {
        return $this->unitId !== $before->unitId
            || $this->spentOn->compare($before->spentOn) !== 0
            || $this->category !== $before->category
            || $this->amount->amount !== $before->amount->amount
            || $this->amount->currency !== $before->amount->currency
            || $this->responsibility !== $before->responsibility;
    }
}
