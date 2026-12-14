<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Domain;

/** Contract late fee terms (DOMAIN §13). A percent value is in basis points, a fixed one in minor units. */
enum LateFeeType: string
{
    case None = 'none';
    case Fixed = 'fixed';
    case Percent = 'percent';
}
