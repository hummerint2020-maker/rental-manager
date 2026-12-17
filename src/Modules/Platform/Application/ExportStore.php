<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use DateTimeImmutable;
use RentalManager\Modules\Platform\Domain\DataExport;

/** The account's data exports (rm_exports), scoped to the context's account. */
interface ExportStore
{
    public function add(int $requestedBy, bool $includeDocuments, DateTimeImmutable $now): DataExport;

    public function find(string $publicId): ?DataExport;

    /** @phpstan-impure */
    public function lock(string $publicId): ?DataExport;

    /** The newest export still marked pending, or null. */
    public function newestPending(): ?DataExport;

    /** @return list<DataExport> newest first */
    public function recent(int $limit): array;

    public function complete(
        int $exportId,
        string $storageKey,
        int $sizeBytes,
        DateTimeImmutable $now,
        DateTimeImmutable $expiresAt
    ): void;

    /** @return list<DataExport> ready exports whose link ran out and whose file is still kept */
    public function expiredWithFiles(DateTimeImmutable $now, int $limit): array;

    public function forgetFile(int $exportId, DateTimeImmutable $now): void;
}
