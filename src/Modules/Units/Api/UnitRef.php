<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Api;

/** A unit as other modules see it. */
final class UnitRef
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $name,
        public readonly bool $archived
    ) {
    }
}
