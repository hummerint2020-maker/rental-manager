<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Domain;

use DateTimeImmutable;

/**
 * An owner's data export (PLAN T9.5). A background job builds the ZIP; the link then works for VALID_HOURS. A
 * request whose job never finished counts as failed after STALE_HOURS, so the owner can ask again. State is read
 * from the dates, so only the daily sweep that deletes old files writes after the job.
 */
final class DataExport
{
    public const VALID_HOURS = 24;
    public const STALE_HOURS = 24;

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $requestedBy,
        public readonly bool $includeDocuments,
        public readonly string $status,
        public readonly ?string $storageKey,
        public readonly ?int $sizeBytes,
        public readonly ?DateTimeImmutable $completedAt,
        public readonly ?DateTimeImmutable $expiresAt,
        public readonly DateTimeImmutable $createdAt
    ) {
    }

    /** pending (being built), failed (never finished), ready (downloadable) or expired. */
    public function state(DateTimeImmutable $now): string
    {
        if ($this->status === 'pending') {
            return $now < $this->createdAt->modify('+' . self::STALE_HOURS . ' hours') ? 'pending' : 'failed';
        }
        return $this->expiresAt !== null && $now < $this->expiresAt && $this->storageKey !== null ? 'ready' : 'expired';
    }
}
