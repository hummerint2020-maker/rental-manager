<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Domain;

/** The stored flag (DOMAIN §5); the displayed status is derived from it and the unit's contracts. */
enum AvailabilityFlag: string
{
    case Available = 'available';
    case Maintenance = 'maintenance';
    case Inactive = 'inactive';
}
