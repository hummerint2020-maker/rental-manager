<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Domain;

/** List filters for GET /renters; search matches the name, mobile or email. */
final class RenterFilter
{
    public function __construct(
        public readonly ?string $partyType,
        public readonly bool $archived,
        public readonly ?string $search
    ) {
    }
}
