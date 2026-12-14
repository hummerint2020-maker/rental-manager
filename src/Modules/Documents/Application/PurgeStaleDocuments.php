<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use DateInterval;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Modules\Documents\Domain\DocumentStatus;

/**
 * Removes the account's pending documents older than 24 hours (DOMAIN §15). The row is removed first, under a lock
 * and only while still pending, so an upload attached in the meantime keeps its file; then the file is deleted.
 */
final class PurgeStaleDocuments
{
    public const AGE = 'PT24H';
    private const BATCH = 100;

    public function __construct(
        private readonly DocumentStore $documents,
        private readonly StorageInterface $storage,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly Clock $clock
    ) {
    }

    /** @return int documents removed */
    public function __invoke(): int
    {
        $before = $this->clock->now()->sub(new DateInterval(self::AGE));
        $removed = 0;
        foreach ($this->documents->stalePending($before, self::BATCH) as $stale) {
            // The row goes first, and only while it is still pending, so a document attached meanwhile keeps its
            // file. The file is deleted after the commit; repeating the work is harmless.
            $gone = $this->work->run(function () use ($stale): bool {
                $document = $this->documents->find($stale->publicId, true);
                if ($document === null || $document->status !== DocumentStatus::Pending) {
                    return false;
                }
                $this->documents->remove($document);
                $this->audit->record('document.purged', 'document', $document->id, [
                    'status' => $document->status->value,
                    'type' => $document->type->value,
                ], [], ['reason' => 'pending_expired']);
                return true;
            });
            if ($gone === true) {
                $this->storage->delete($stale->storageKey);
                ++$removed;
            }
        }
        return $removed;
    }
}
