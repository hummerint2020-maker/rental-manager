<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** Stored charge status (DOMAIN §8). Pending verification is never a charge status. */
enum ChargeStatus: string
{
    case Open = 'open';
    case Settled = 'settled';
    case Waived = 'waived';
    case Cancelled = 'cancelled';
}
