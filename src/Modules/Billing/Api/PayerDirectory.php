<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Time\LocalDate;

/**
 * Finds renters of the current account for Billing. Billing may not read the Renters module, so Leasing, which
 * may read both, provides this (AGENTS.md module directions). Another account's renter is never found.
 */
interface PayerDirectory
{
    public function byPublicId(string $publicId): ?Payer;

    public function byId(int $renterId): ?Payer;

    /**
     * Several renters of the current account in one read; unknown ids are left out.
     *
     * @param list<int> $renterIds
     * @return array<int, Payer> by id
     */
    public function byIds(array $renterIds): array;

    /**
     * Contracts of the current account with their unit names, renters and statuses; an unknown id is left out.
     *
     * @param list<int> $contractIds
     * @return array<int, Lease> by contract id
     */
    public function leases(array $contractIds): array;

    /** One contract of the current account with its renter, unit, status and grace days; null when unknown. */
    public function lease(string $contractPublicId): ?Lease;

    /** A unit of the current account; null when unknown. */
    public function unit(string $publicId): ?PropertyUnit;

    /**
     * @param list<int> $unitIds
     * @return array<int, PropertyUnit> by id
     */
    public function units(array $unitIds): array;

    /** The active contract on the unit whose period (to its termination, if any) includes $on; null when none. */
    public function leaseOn(int $unitId, LocalDate $on): ?Lease;

    /**
     * The units the renter holds under an active contract today (their own account only), by unit name.
     *
     * @return list<PropertyUnit>
     */
    public function rentedUnits(int $renterId): array;
}
