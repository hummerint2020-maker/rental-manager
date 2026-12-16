<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Domain;

use RentalManager\Kernel\Time\LocalDate;

/** The expense board's filters; null means any. */
final class ExpenseFilter
{
    public function __construct(
        public readonly ?int $unitId = null,
        public readonly ?string $category = null,
        public readonly ?string $responsibility = null,
        public readonly ?LocalDate $from = null,
        public readonly ?LocalDate $to = null,
        public readonly bool $archived = false
    ) {
    }
}
