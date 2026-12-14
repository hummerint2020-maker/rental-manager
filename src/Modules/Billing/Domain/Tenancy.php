<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** A contract a charge belongs to, as a receipt names it: the contract's public id and its unit's name. */
final class Tenancy
{
    public function __construct(
        public readonly int $contractId,
        public readonly string $contractPublicId,
        public readonly ?string $unitName
    ) {
    }
}
