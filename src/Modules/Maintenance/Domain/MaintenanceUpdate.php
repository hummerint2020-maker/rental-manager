<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Domain;

use DateTimeImmutable;

/** One entry of a request's history: a note with photos, a status change, or both. */
final class MaintenanceUpdate
{
    public const NOTE_MAX = 2000;
    public const PHOTOS_MAX = 5;

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $requestId,
        public readonly ?int $authorId,
        public readonly string $authorType,
        public readonly ?MaintenanceStatus $from,
        public readonly ?MaintenanceStatus $to,
        public readonly ?string $note,
        public readonly DateTimeImmutable $createdAt
    ) {
    }
}
