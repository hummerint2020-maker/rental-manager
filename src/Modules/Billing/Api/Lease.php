<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

/** A contract as a receipt names it: its public id and the unit it lets. */
final class Lease
{
    public function __construct(
        public readonly int $contractId,
        public readonly string $contractPublicId,
        public readonly ?string $unitName
    ) {
    }
}
