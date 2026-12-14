<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Schedule;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\ChargeType;

/** One line of a calculated schedule. */
final class ScheduledCharge
{
    public function __construct(
        public readonly ChargeType $type,
        public readonly LocalDate $periodStart,
        public readonly LocalDate $periodEnd,
        public readonly LocalDate $dueDate,
        public readonly Money $amount,
        public readonly bool $prorated = false
    ) {
    }
}
