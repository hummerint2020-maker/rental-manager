<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\StorageException;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;

/**
 * The owner's data export (PLAN T9.5): ask for one, see the recent ones and download a ready ZIP while its link is
 * valid. The ZIP is built by BuildDataExport from the `export.requested` outbox event. One export is built at a
 * time (409 export_in_progress). The owner can export while the account is read-only or blocked (DOMAIN §3).
 */
final class DataExports
{
    public const EVENT = 'export.requested';
    private const RECENT = 10;

    public function __construct(
        private readonly ExportStore $exports,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly StorageInterface $storage,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /** @return array<string, mixed> */
    public function request(bool $includeDocuments): array
    {
        $now = $this->clock->now();
        $export = $this->work->run(function () use ($includeDocuments, $now) {
            $pending = $this->exports->newestPending();
            if ($pending !== null && $pending->state($now) === 'pending') {
                throw new Conflict('export_in_progress', 'An export is already being prepared.');
            }
            $export = $this->exports->add((int) $this->context->userId, $includeDocuments, $now);
            $this->audit->record('export.requested', 'export', $export->id, [], [], [
                'include_documents' => $includeDocuments,
            ]);
            $this->events->record(self::EVENT, ['export_id' => $export->publicId]);
            return $export;
        });
        return DataExportView::of($export, $now);
    }

    /** @return list<array<string, mixed>> */
    public function recent(): array
    {
        $now = $this->clock->now();
        return array_map(
            static fn ($export): array => DataExportView::of($export, $now),
            $this->exports->recent(self::RECENT)
        );
    }

    /** @return array{stream: resource, size: int, mime: string, filename: string} */
    public function download(string $publicId): array
    {
        $export = $this->exports->find($publicId);
        if ($export === null || $export->state($this->clock->now()) !== 'ready' || $export->storageKey === null) {
            throw new NotFound('not_found', 'Export not found.');
        }
        $key = $export->storageKey;
        try {
            $size = $this->storage->size($key);
            $stream = $this->storage->open($key);
        } catch (StorageException $missing) {
            throw new NotFound('not_found', 'Export not found.', [], $missing);
        }
        $this->work->run(function () use ($export): void {
            $this->audit->record('export.downloaded', 'export', $export->id, [], []);
        });
        return [
            'stream' => $stream,
            'size' => $size,
            'mime' => 'application/zip',
            'filename' => 'rental-manager-export-' . $export->createdAt->format('Y-m-d') . '.zip',
        ];
    }
}
