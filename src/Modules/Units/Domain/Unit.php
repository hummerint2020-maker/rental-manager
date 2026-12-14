<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Domain;

use DateTimeImmutable;

final class Unit
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly UnitDetails $details,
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
