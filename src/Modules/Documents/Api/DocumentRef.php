<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Api;

final class DocumentRef
{
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $status,
        public readonly bool $sensitive,
        public readonly bool $internal,
        public readonly ?string $ownerType,
        public readonly ?int $ownerId
    ) {
    }
}
