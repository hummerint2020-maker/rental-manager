<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RentalManager\Modules\Platform\Domain\DataExport;

final class DataExportView
{
    /** @return array<string, mixed> */
    public static function of(DataExport $export, DateTimeImmutable $now): array
    {
        $utc = new DateTimeZone('UTC');
        $time = static fn (?DateTimeImmutable $at): ?string => $at?->setTimezone($utc)->format(DateTimeInterface::ATOM);
        $state = $export->state($now);
        return [
            'id' => $export->publicId,
            'state' => $state,
            'include_documents' => $export->includeDocuments,
            'size_bytes' => $state === 'ready' ? $export->sizeBytes : null,
            'requested_at' => $time($export->createdAt),
            'completed_at' => $time($export->completedAt),
            'expires_at' => $time($export->expiresAt),
        ];
    }
}
