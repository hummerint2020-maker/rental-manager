<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Schedule;

/** How rent grows on each anniversary of the start date (DOMAIN §7). */
enum IncreaseType: string
{
    case None = 'none';
    /** The value is in basis points: 1000 is 10%. */
    case Percent = 'percent';
    /** The value is in minor units of the contract currency. */
    case Fixed = 'fixed';
}
