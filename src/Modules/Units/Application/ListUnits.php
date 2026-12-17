<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;
use RentalManager\Modules\Units\Domain\AvailabilityFlag;
use RentalManager\Modules\Units\Domain\Unit;
use RentalManager\Modules\Units\Domain\UnitFilter;

/** GET /units: filters by type, derived status and archive state; renters get their own units only. */
final class ListUnits
{
    public function __construct(
        private readonly UnitStore $units,
        private readonly UnitOccupancy $occupancy,
        private readonly UnitAccess $access
    ) {
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    public function __invoke(
        ?string $type,
        ?string $status,
        bool $archived,
        ?string $search,
        int $offset,
        int $limit
    ): array {
        $occupied = $this->occupancy->occupied();
        $only = $this->access->renterUnitIds();
        $exclude = [];
        $flag = null;
        if ($status === UnitOccupancy::RENTED || $status === UnitOccupancy::RESERVED) {
            $matching = array_keys(array_filter($occupied, static fn (string $s): bool => $s === $status));
            $only = $only === null ? $matching : array_values(array_intersect($only, $matching));
        } elseif ($status !== null && AvailabilityFlag::tryFrom($status) !== null) {
            $flag = $status;
            $exclude = array_keys($occupied);
        }
        $filter = new UnitFilter($type, $flag, $archived, $search);
        [$page, $total] = $this->units->search($filter, $only, $exclude, $offset, $limit);
        return [array_map(fn (Unit $unit): array => $this->access->view($unit, $occupied), $page), $total];
    }
}
