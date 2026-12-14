<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/**
 * The contract terms the schedule depends on (DOMAIN §7). `increaseType` is none, percent or fixed; a percent
 * value is in basis points and a fixed one in minor units.
 */
final class ContractSchedule
{
    public function __construct(
        public readonly LocalDate $startDate,
        public readonly LocalDate $endDate,
        public readonly Money $rent,
        public readonly int $frequency,
        public readonly ?int $dueDay,
        public readonly string $increaseType,
        public readonly int $increaseValue,
        public readonly Money $deposit,
        public readonly bool $depositCarriedOver,
        public readonly ?LocalDate $trackingStartDate
    ) {
    }
}
