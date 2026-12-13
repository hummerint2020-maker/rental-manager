<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

final class Membership
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $userId,
        public readonly string $role,
        public readonly string $status
    ) {
    }
}
