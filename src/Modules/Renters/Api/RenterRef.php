<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Api;

/** A renter as other modules see it. */
final class RenterRef
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $fullName,
        public readonly bool $archived
    ) {
    }
}
