<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\StorageException;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Modules\Documents\Domain\DisplayName;
use RentalManager\Modules\Documents\Domain\Document;

/**
 * GET /documents/{id}/download. A sensitive document (DOMAIN §15) is audited before any byte leaves, and the
 * audit row names the document and its type only. A row whose file is gone answers 404.
 */
final class DownloadDocument
{
    public function __construct(
        private readonly DocumentAccess $access,
        private readonly StorageInterface $storage,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit
    ) {
    }

    /** @return array{stream: resource, size: int, mime: string, filename: string} */
    public function __invoke(string $publicId): array
    {
        $document = $this->access->load($publicId);
        try {
            $size = $this->storage->size($document->storageKey);
        } catch (StorageException $missing) {
            throw new NotFound('not_found', 'Document not found.', [], $missing);
        }
        if ($document->type->sensitive()) {
            $this->work->run(function () use ($document): void {
                $this->audit->record('document.downloaded', 'document', $document->id, [], [], [
                    'type' => $document->type->value,
                ]);
            });
        }
        return [
            'stream' => $this->open($document),
            'size' => $size,
            'mime' => $document->format->value,
            'filename' => DisplayName::download($document->name, $document->format),
        ];
    }

    /** @return resource */
    private function open(Document $document)
    {
        try {
            return $this->storage->open($document->storageKey);
        } catch (StorageException $missing) {
            throw new NotFound('not_found', 'Document not found.', [], $missing);
        }
    }
}
