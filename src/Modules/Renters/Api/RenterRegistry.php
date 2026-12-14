<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Api;

/** Finds renters of the current account for other modules. A renter of another account is never found. */
interface RenterRegistry
{
    public function byPublicId(string $publicId): ?RenterRef;

    public function byId(int $renterId): ?RenterRef;

    /**
     * @param list<int> $renterIds
     * @return array<int, RenterRef> by id
     */
    public function byIds(array $renterIds): array;
}
