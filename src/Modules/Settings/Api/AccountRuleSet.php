<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Api;

use RentalManager\Kernel\Money\RoundingMode;

/** The account settings that money and dates depend on. */
final class AccountRuleSet
{
    public function __construct(
        public readonly string $timezone,
        public readonly string $currency,
        public readonly RoundingMode $roundingMode,
        public readonly int $roundingUnit,
        public readonly int $defaultGraceDays
    ) {
    }
}
