<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\Tenancy;

/** Renters of the current account; another account's renter is never found. */
interface Parties
{
    public function find(string $publicId): ?Party;

    public function byId(int $renterId): ?Party;

    /**
     * @param list<int> $renterIds
     * @return array<int, Party> by renter id; unknown ids are left out
     */
    public function byIds(array $renterIds): array;

    /**
     * @param list<int> $contractIds
     * @return array<int, Tenancy> by contract id; unknown ids are left out
     */
    public function tenancies(array $contractIds): array;

    /** A contract of the current account by its public id, with its renter, unit, status and grace days. */
    public function tenancy(string $contractPublicId): ?Tenancy;
}
