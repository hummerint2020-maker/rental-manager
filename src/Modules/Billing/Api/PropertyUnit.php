<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

/** A unit of the current account as Billing and the modules that go through it see one. */
final class PropertyUnit
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $name,
        public readonly bool $archived
    ) {
    }
}
