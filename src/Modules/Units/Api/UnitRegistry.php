<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Api;

/** Finds units of the current account for other modules. A unit of another account is never found. */
interface UnitRegistry
{
    public function byPublicId(string $publicId): ?UnitRef;

    /** Reads the unit and locks its row until the caller's unit of work ends (DOMAIN §6, overlap). */
    public function lock(int $unitId): ?UnitRef;

    /**
     * @param list<int> $unitIds
     * @return array<int, UnitRef> by id
     */
    public function byIds(array $unitIds): array;
}
