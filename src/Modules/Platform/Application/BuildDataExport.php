<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Outbox\EventListener;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Modules\Platform\Domain\DataExport;

/**
 * Builds a requested export in the background (PLAN T9.5) from the `export.requested` outbox event. The ZIP is
 * written outside any transaction, then a short Unit of Work marks the export ready for VALID_HOURS. An export that
 * is no longer pending (built by an earlier try) is left alone, and a file built twice is removed again.
 */
final class BuildDataExport implements EventListener
{
    public function __construct(
        private readonly ExportStore $exports,
        private readonly ExportArchiver $archiver,
        private readonly StorageInterface $storage,
        private readonly UnitOfWork $work,
        private readonly Clock $clock
    ) {
    }

    public function handle(string $eventId, string $name, array $payload): void
    {
        $publicId = $payload['export_id'] ?? null;
        $export = is_string($publicId) ? $this->exports->find($publicId) : null;
        if ($export === null || $export->status !== 'pending') {
            return;
        }
        $file = $this->archiver->build($export->includeDocuments, $this->clock->now());
        $kept = $this->work->run(function () use ($export, $file): bool {
            $current = $this->exports->lock($export->publicId);
            if ($current === null || $current->status !== 'pending') {
                return false;
            }
            $now = $this->clock->now();
            $expires = $now->modify('+' . DataExport::VALID_HOURS . ' hours');
            $this->exports->complete($current->id, $file['key'], $file['size'], $now, $expires);
            return true;
        });
        if (!$kept) {
            $this->storage->delete($file['key']);
        }
    }
}
