<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

/**
 * A contract as Billing sees it: its public id and the unit it lets, as a receipt names them, and for a charge
 * added by hand its renter, unit, status (a ContractStatus value), grace days and late fee
 * terms (`late_fee_type` none, fixed or percent; the value is minor units or basis points, DOMAIN §13).
 */
final class Lease
{
    public function __construct(
        public readonly int $contractId,
        public readonly string $contractPublicId,
        public readonly ?string $unitName,
        public readonly int $renterId = 0,
        public readonly int $unitId = 0,
        public readonly string $status = '',
        public readonly int $graceDays = 0,
        public readonly string $lateFeeType = 'none',
        public readonly int $lateFeeValue = 0,
        public readonly string $unitPublicId = ''
    ) {
    }
}
