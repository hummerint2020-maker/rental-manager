<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Domain;

use DateTimeImmutable;

final class Document
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly DocumentType $type,
        public readonly DocumentStatus $status,
        public readonly string $storageKey,
        public readonly FileFormat $format,
        public readonly int $sizeBytes,
        public readonly string $name,
        public readonly string $checksum,
        public readonly ?string $ownerType,
        public readonly ?int $ownerId,
        public readonly ?int $renterId,
        public readonly bool $internal,
        public readonly ?int $uploadedBy,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?DateTimeImmutable $attachedAt
    ) {
    }

    /** DOMAIN §15: renters see documents attached to their own entities and not marked internal. */
    public function visibleToRenter(int $renterId): bool
    {
        return $this->status === DocumentStatus::Attached && !$this->internal && $this->renterId === $renterId;
    }
}
