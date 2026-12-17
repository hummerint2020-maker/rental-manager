<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Infrastructure;

use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\Lease;
use RentalManager\Modules\Billing\Api\Payer;
use RentalManager\Modules\Billing\Api\PayerDirectory;
use RentalManager\Modules\Billing\Api\PropertyUnit;
use RentalManager\Modules\Leasing\Application\ContractStore;
use RentalManager\Modules\Leasing\Domain\Contract;
use RentalManager\Modules\Renters\Api\RenterRef;
use RentalManager\Modules\Renters\Api\RenterRegistry;
use RentalManager\Modules\Units\Api\UnitRef;
use RentalManager\Modules\Units\Api\UnitRegistry;

/** Lets Billing find the renters it records money for, and the contracts and units its receipts name. */
final class BillingPayers implements PayerDirectory
{
    public function __construct(
        private readonly RenterRegistry $renters,
        private readonly ContractStore $contracts,
        private readonly UnitRegistry $units
    ) {
    }

    public function byPublicId(string $publicId): ?Payer
    {
        return self::payer($this->renters->byPublicId($publicId));
    }

    public function byId(int $renterId): ?Payer
    {
        return self::payer($this->renters->byId($renterId));
    }

    public function byIds(array $renterIds): array
    {
        $payers = [];
        foreach ($this->renters->byIds(array_values(array_unique($renterIds))) as $id => $renter) {
            $payer = self::payer($renter);
            if ($payer !== null) {
                $payers[$id] = $payer;
            }
        }
        return $payers;
    }

    public function leases(array $contractIds): array
    {
        $contracts = $this->contracts->findByIds($contractIds);
        $units = $this->units->byIds(array_values(array_unique(array_map(
            static fn (Contract $contract): int => $contract->terms()->unitId,
            array_values($contracts)
        ))));
        $leases = [];
        foreach ($contracts as $id => $contract) {
            $terms = $contract->terms();
            $leases[$id] = new Lease(
                $id,
                $contract->publicId,
                ($units[$terms->unitId] ?? null)?->name,
                $terms->renterId,
                $terms->unitId,
                $contract->status()->value,
                $terms->graceDays,
                $terms->lateFeeType->value,
                $terms->lateFeeValue,
                ($units[$terms->unitId] ?? null)?->publicId ?? ''
            );
        }
        return $leases;
    }

    public function lease(string $contractPublicId): ?Lease
    {
        $contract = $this->contracts->find($contractPublicId);
        if ($contract === null) {
            return null;
        }
        $terms = $contract->terms();
        $unit = $this->units->byIds([$terms->unitId])[$terms->unitId] ?? null;
        return new Lease(
            $contract->id,
            $contract->publicId,
            $unit?->name,
            $terms->renterId,
            $terms->unitId,
            $contract->status()->value,
            $terms->graceDays,
            $terms->lateFeeType->value,
            $terms->lateFeeValue,
            $unit?->publicId ?? ''
        );
    }

    public function unit(string $publicId): ?PropertyUnit
    {
        $unit = $this->units->byPublicId($publicId);
        return $unit === null ? null : self::place($unit);
    }

    public function units(array $unitIds): array
    {
        return array_map(self::place(...), $this->units->byIds(array_values(array_unique($unitIds))));
    }

    public function leaseOn(int $unitId, LocalDate $on): ?Lease
    {
        [$active] = $this->contracts->search(['active'], $unitId, null, 0, 100);
        foreach ($active as $contract) {
            $terms = $contract->terms();
            if ($terms->startDate->compare($on) <= 0 && $contract->effectiveEnd()->compare($on) >= 0) {
                return $this->lease($contract->publicId);
            }
        }
        return null;
    }

    public function rentedUnits(int $renterId): array
    {
        [$active] = $this->contracts->search(['active'], null, $renterId, 0, 100);
        $ids = array_values(array_unique(array_map(
            static fn ($contract): int => $contract->terms()->unitId,
            $active
        )));
        $units = array_values(array_map(self::place(...), $ids === [] ? [] : $this->units->byIds($ids)));
        usort($units, static fn (PropertyUnit $a, PropertyUnit $b): int => strcmp($a->name, $b->name));
        return $units;
    }

    private static function place(UnitRef $unit): PropertyUnit
    {
        return new PropertyUnit($unit->id, $unit->publicId, $unit->name, $unit->archived);
    }

    private static function payer(?RenterRef $renter): ?Payer
    {
        return $renter === null ? null : new Payer($renter->id, $renter->publicId, $renter->fullName);
    }
}
