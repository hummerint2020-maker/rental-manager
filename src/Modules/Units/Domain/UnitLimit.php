<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Domain;

/**
 * `units.max` (DOMAIN §16): the account's entitlement, checked when a unit is created or restored. Archived units
 * do not count, so restoring one checks the limit again.
 */
final class UnitLimit
{
    public static function allows(int $activeUnits, int $limit): bool
    {
        return $activeUnits < $limit;
    }
}
