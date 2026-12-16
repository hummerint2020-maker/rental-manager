<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Domain;

/** The maintenance board's filters; null means any. A renter's board always carries their renter id. */
final class MaintenanceFilter
{
    /** @param list<MaintenanceStatus> $statuses */
    public function __construct(
        public readonly array $statuses = [],
        public readonly ?int $unitId = null,
        public readonly ?int $renterId = null
    ) {
    }
}
