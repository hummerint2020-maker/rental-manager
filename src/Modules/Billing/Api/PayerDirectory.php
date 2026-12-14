<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

/**
 * Finds renters of the current account for Billing. Billing may not read the Renters module, so Leasing, which
 * may read both, provides this (AGENTS.md module directions). Another account's renter is never found.
 */
interface PayerDirectory
{
    public function byPublicId(string $publicId): ?Payer;

    public function byId(int $renterId): ?Payer;

    /**
     * Contracts of the current account with their unit names; an unknown id is left out.
     *
     * @param list<int> $contractIds
     * @return array<int, Lease> by contract id
     */
    public function leases(array $contractIds): array;
}
