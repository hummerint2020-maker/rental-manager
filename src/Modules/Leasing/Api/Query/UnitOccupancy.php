<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Api\Query;

/**
 * Read-only contract facts the Units module needs for a unit's derived status (DOMAIN §5), scoped to the
 * current account. Until contracts arrive in Phase 4 the implementation reports no contracts.
 */
interface UnitOccupancy
{
    public const RENTED = 'rented';
    public const RESERVED = 'reserved';

    /** @return array<int, string> unit id => RENTED or RESERVED, for units with an active contract */
    public function occupied(): array;

    public function hasActiveContract(int $unitId): bool;

    /** @return list<int> ids of the units on the renter's contracts */
    public function unitsOfRenter(int $renterId): array;
}
