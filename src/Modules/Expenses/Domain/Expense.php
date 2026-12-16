<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Domain;

use DateTimeImmutable;

final class Expense
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        private ExpenseDetails $details,
        private ?int $chargeId,
        private ?DateTimeImmutable $archivedAt,
        public readonly ?int $createdBy,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $updatedAt
    ) {
    }

    public function details(): ExpenseDetails
    {
        return $this->details;
    }

    public function chargeId(): ?int
    {
        return $this->chargeId;
    }

    public function archivedAt(): ?DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function change(ExpenseDetails $details, ?int $chargeId): void
    {
        $this->details = $details;
        $this->chargeId = $chargeId;
    }

    public function archive(DateTimeImmutable $now): void
    {
        $this->archivedAt ??= $now;
    }

    public function restore(): void
    {
        $this->archivedAt = null;
    }
}
