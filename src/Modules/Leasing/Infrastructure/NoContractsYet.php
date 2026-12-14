<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Infrastructure;

use RentalManager\Modules\Leasing\Api\Query\RenterContracts;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;

/**
 * Stand-in until contracts exist (PLAN T3.2, replaced in Phase 4): every unit shows its stored flag
 * and no renter is tied to a contract.
 */
final class NoContractsYet implements UnitOccupancy, RenterContracts
{
    public function occupied(): array
    {
        return [];
    }

    public function hasActiveContract(int $unitId): bool
    {
        return false;
    }

    public function unitsOfRenter(int $renterId): array
    {
        return [];
    }

    public function renterHasActiveContract(int $renterId): bool
    {
        return false;
    }
}
