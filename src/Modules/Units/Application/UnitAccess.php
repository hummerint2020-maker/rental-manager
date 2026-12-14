<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;
use RentalManager\Modules\Units\Domain\Unit;

/** Loads a unit the caller may see and derives its status (DOMAIN §5). Renters only reach their own units. */
final class UnitAccess
{
    public function __construct(
        private readonly UnitStore $units,
        private readonly UnitOccupancy $occupancy,
        private readonly AccountContext $context
    ) {
    }

    public function load(string $publicId, bool $forUpdate = false): Unit
    {
        $unit = $this->units->find($publicId, $forUpdate);
        if ($unit === null || !$this->visible($unit)) {
            throw new NotFound('not_found', 'Unit not found.');
        }
        return $unit;
    }

    public function isRenter(): bool
    {
        return $this->context->renterId !== null && $this->context->role === 'renter';
    }

    /** @return list<int>|null ids a renter may see; null for staff */
    public function renterUnitIds(): ?array
    {
        return $this->isRenter() ? $this->occupancy->unitsOfRenter((int) $this->context->renterId) : null;
    }

    public function status(Unit $unit): string
    {
        return $this->occupancy->occupied()[$unit->id] ?? $unit->details->availabilityFlag;
    }

    /** @return array<string, mixed> */
    public function view(Unit $unit): array
    {
        return $this->isRenter() ? UnitView::renter($unit) : UnitView::staff($unit, $this->status($unit));
    }

    private function visible(Unit $unit): bool
    {
        $ids = $this->renterUnitIds();
        return $ids === null || in_array($unit->id, $ids, true);
    }
}
