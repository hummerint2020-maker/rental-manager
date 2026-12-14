<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Domain;

/**
 * Temporary `units.max` (PLAN T3.2): a constant until plans and entitlements arrive in T9.1. Archived units
 * do not count, so restoring one checks the limit again.
 */
final class UnitLimit
{
    public const MAX = 500;

    public static function allows(int $activeUnits, int $limit = self::MAX): bool
    {
        return $activeUnits < $limit;
    }
}
