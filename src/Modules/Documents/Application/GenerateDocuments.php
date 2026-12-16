<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use InvalidArgumentException;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\StorageException;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Tenancy\AccountPublicIds;
use RentalManager\Modules\Documents\Domain\DisplayName;
use RentalManager\Modules\Documents\Domain\Document;
use RentalManager\Modules\Documents\Domain\DocumentType;
use RentalManager\Modules\Documents\Domain\FileFormat;
use RentalManager\Modules\Documents\Domain\PreparedFile;
use Throwable;

/**
 * The use cases behind Documents\Api\GeneratedDocuments. The file is written before the Unit of Work, because one
 * may run twice, and removed again if the row cannot be written. Two requests that both find no copy both make
 * one; `find` then serves the newest.
 */
final class GenerateDocuments
{
    private const OWNER = '/^[a-z][a-z_]{1,31}$/D';

    public function __construct(
        private readonly DocumentStore $documents,
        private readonly StorageInterface $storage,
        private readonly AccountPublicIds $accounts,
        private readonly AccountContext $context,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly Clock $clock
    ) {
    }

    /** @return null|array{document: Document, stream: resource, size: int} */
    public function find(string $typeName, string $ownerType, int $ownerId): ?array
    {
        $type = self::type($typeName);
        $copies = array_reverse($this->copies($type, $ownerType, $ownerId));
        foreach ($copies as $document) {
            try {
                return [
                    'document' => $document,
                    'size' => $this->storage->size($document->storageKey),
                    'stream' => $this->storage->open($document->storageKey),
                ];
            } catch (StorageException) {
                continue;
            }
        }
        return null;
    }

    /** @return array{document: Document, stream: resource, size: int} */
    public function store(
        string $typeName,
        string $contents,
        string $name,
        string $ownerType,
        int $ownerId,
        ?int $renterId
    ): array {
        $type = self::type($typeName);
        if (preg_match(self::OWNER, $ownerType) !== 1 || $ownerId < 1 || ($renterId !== null && $renterId < 1)) {
            throw new InvalidArgumentException('Generated documents attach to a named owner with a positive id.');
        }
        if (!str_starts_with($contents, '%PDF-') || strlen($contents) > FileFormat::Pdf->maxBytes()) {
            throw new InvalidArgumentException('Generated documents must be PDF files within the size limit.');
        }
        $file = new PreparedFile('', FileFormat::Pdf, strlen($contents), hash('sha256', $contents));
        $key = $this->storage->storeContents($this->accounts->publicId($this->context->accountId), $contents);
        try {
            $document = $this->work->run(
                function () use ($type, $file, $key, $name, $ownerType, $ownerId, $renterId): Document {
                    $now = $this->clock->now();
                    $document = $this->documents->add($type, $file, $key, DisplayName::clean($name), null, $now);
                    $this->documents->attach($document, $ownerType, $ownerId, $renterId, false, $now);
                    foreach ($this->copies($type, $ownerType, $ownerId) as $earlier) {
                        if ($earlier->id !== $document->id && !$this->storage->exists($earlier->storageKey)) {
                            $this->documents->remove($earlier);
                        }
                    }
                    $this->audit->record('document.generated', 'document', $document->id, [], [
                        'type' => $type->value,
                        'owner_type' => $ownerType,
                        'owner_id' => $ownerId,
                        'size_bytes' => $file->sizeBytes,
                    ]);
                    return $this->documents->find($document->publicId) ?? $document;
                }
            );
        } catch (Throwable $error) {
            $this->storage->delete($key);
            throw $error;
        }
        return ['document' => $document, 'stream' => $this->storage->open($key), 'size' => $file->sizeBytes];
    }

    /** Removes the rows and files of every copy; called inside the caller's Unit of Work. */
    public function discard(string $typeName, string $ownerType, int $ownerId): void
    {
        $type = self::type($typeName);
        foreach ($this->copies($type, $ownerType, $ownerId) as $document) {
            $this->documents->remove($document);
            $this->storage->delete($document->storageKey);
            $this->audit->record('document.discarded', 'document', $document->id, [], [], [
                'type' => $type->value,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
            ]);
        }
    }

    /** @return list<Document> oldest first */
    private function copies(DocumentType $type, string $ownerType, int $ownerId): array
    {
        return array_values(array_filter(
            $this->documents->attachedTo($ownerType, $ownerId),
            static fn (Document $document): bool => $document->type === $type
        ));
    }

    private static function type(string $typeName): DocumentType
    {
        $type = DocumentType::tryFrom($typeName);
        if ($type === null || in_array($typeName, DocumentType::uploadable(), true)) {
            throw new InvalidArgumentException('Only system-made document types can be generated.');
        }
        return $type;
    }
}
