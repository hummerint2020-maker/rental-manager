<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Application;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** An expense as the form sends it: the unit by public id and an optional uploaded invoice. */
final class ExpenseInput
{
    public function __construct(
        public readonly string $unitId,
        public readonly LocalDate $spentOn,
        public readonly string $category,
        public readonly Money $amount,
        public readonly ?string $supplier,
        public readonly ?string $method,
        public readonly ?string $note,
        public readonly string $responsibility,
        public readonly ?string $documentId
    ) {
    }
}
