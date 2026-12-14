<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Domain;

use DateTimeImmutable;

/** A stored renter. The sealed id number only leaves the module through the audited reveal. */
final class Renter
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly RenterDetails $details,
        public readonly ?string $idNumberSealed,
        public readonly ?string $idNumberLast4,
        public readonly ?DateTimeImmutable $archivedAt,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $updatedAt
    ) {
    }

    public function archived(): bool
    {
        return $this->archivedAt !== null;
    }
}
