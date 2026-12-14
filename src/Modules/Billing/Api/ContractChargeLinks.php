<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

/** Who a contract's charges belong to, copied onto each charge so Billing never reads Leasing's tables. */
final class ContractChargeLinks
{
    public function __construct(
        public readonly int $contractId,
        public readonly int $renterId,
        public readonly int $unitId,
        public readonly int $graceDays
    ) {
    }
}
