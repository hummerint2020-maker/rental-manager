<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Domain;

final class AccountSummary
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $name,
        public readonly string $adminStatus
    ) {
    }
}
