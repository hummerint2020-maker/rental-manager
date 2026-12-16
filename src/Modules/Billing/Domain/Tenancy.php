<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/**
 * A contract a charge belongs to: the contract's public id and its unit's name, as a receipt names them, and for a
 * charge added by hand its renter, unit, status and grace days.
 */
final class Tenancy
{
    public function __construct(
        public readonly int $contractId,
        public readonly string $contractPublicId,
        public readonly ?string $unitName,
        public readonly int $renterId = 0,
        public readonly int $unitId = 0,
        public readonly string $status = '',
        public readonly int $graceDays = 0,
        public readonly string $unitPublicId = ''
    ) {
    }
}
