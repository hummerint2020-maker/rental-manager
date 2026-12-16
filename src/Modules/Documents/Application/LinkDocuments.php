<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Modules\Documents\Domain\Document;
use RentalManager\Modules\Documents\Domain\DocumentStatus;

/** The use cases behind Documents\\Api\\DocumentLinker and StorageUsage; the Api adapter lives in Infrastructure. */
final class LinkDocuments
{
    private const OWNER = '/^[a-z][a-z_]{1,31}$/D';

    public function __construct(
        private readonly DocumentStore $documents,
        private readonly AuditLog $audit,
        private readonly Clock $clock
    ) {
    }

    public function attach(
        string $documentId,
        string $ownerType,
        int $ownerId,
        ?int $renterId = null,
        bool $internal = false,
        ?string $type = null,
        ?int $uploadedBy = null
    ): Document {
        if (preg_match(self::OWNER, $ownerType) !== 1 || $ownerId < 1 || ($renterId !== null && $renterId < 1)) {
            throw new DomainRuleException('invalid_owner', 'Documents attach to a named owner with a positive id.');
        }
        $document = $this->documents->find($documentId, true);
        if ($document === null || ($uploadedBy !== null && $document->uploadedBy !== $uploadedBy)) {
            throw new NotFound('document_not_found', 'Document not found.');
        }
        if ($type !== null && $document->type->value !== $type) {
            throw new DomainRuleException(
                'document_type_mismatch',
                'This document is not of the kind needed here.',
                ['type' => $type]
            );
        }
        if ($document->status === DocumentStatus::Attached) {
            if ($document->ownerType === $ownerType && $document->ownerId === $ownerId) {
                return $document;
            }
            throw new Conflict('document_already_attached', 'This document belongs to something else.');
        }
        if (!$this->documents->attach($document, $ownerType, $ownerId, $renterId, $internal, $this->clock->now())) {
            throw new Conflict('document_already_attached', 'This document belongs to something else.');
        }
        $this->audit->record('document.attached', 'document', $document->id, ['status' => 'pending'], [
            'status' => 'attached',
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
            'internal' => $internal,
        ]);
        return $this->documents->find($documentId) ?? throw new NotFound('document_not_found', 'Gone.');
    }

    /** @return list<Document> */
    public function attachedTo(string $ownerType, int $ownerId): array
    {
        return $this->documents->attachedTo($ownerType, $ownerId);
    }

    public function bytesUsed(): int
    {
        return $this->documents->bytesUsed();
    }
}
