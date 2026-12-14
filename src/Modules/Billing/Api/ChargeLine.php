<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** One charge of a contract's schedule, before it exists: what the preview shows and generation creates. */
final class ChargeLine
{
    public function __construct(
        public readonly string $type,
        public readonly ?LocalDate $periodStart,
        public readonly ?LocalDate $periodEnd,
        public readonly LocalDate $dueDate,
        public readonly Money $amount,
        public readonly ?string $description = null
    ) {
    }
}
