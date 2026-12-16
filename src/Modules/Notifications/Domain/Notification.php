<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Domain;

use DateTimeImmutable;

final class Notification
{
    /** @param array<string, int|string|bool|null> $data */
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $type,
        public readonly string $entityType,
        public readonly string $entityId,
        public readonly array $data,
        public readonly ?DateTimeImmutable $readAt,
        public readonly DateTimeImmutable $createdAt
    ) {
    }
}
