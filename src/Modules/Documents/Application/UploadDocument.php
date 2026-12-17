<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Tenancy\AccountPublicIds;
use RentalManager\Modules\Documents\Domain\DisplayName;
use RentalManager\Modules\Documents\Domain\DocumentType;
use RentalManager\Modules\Documents\Domain\FileFormat;
use Throwable;

/**
 * POST /documents: checks and cleans the file, stores it in the account's private folder and records it as
 * `pending` until another module attaches it (DOMAIN §15). The file is written before the transaction because a
 * Unit of Work may run twice; if the row cannot be written, the stored file is removed again. An upload that would
 * take the account past `storage.mb` is refused (DOMAIN §16); generated documents are not checked.
 */
final class UploadDocument
{
    public function __construct(
        private readonly FileSanitizer $sanitizer,
        private readonly StorageInterface $storage,
        private readonly AccountPublicIds $accounts,
        private readonly DocumentStore $documents,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly AccountContext $context,
        private readonly Clock $clock,
        private readonly Entitlements $entitlements
    ) {
    }

    /** @return list<string> the document types a person may upload directly */
    public static function types(): array
    {
        return DocumentType::uploadable();
    }

    /** @return array<string, mixed> */
    public function __invoke(
        string $typeName,
        string $path,
        int $size,
        string $clientName,
        bool $consent = false
    ): array {
        $type = DocumentType::tryFrom($typeName);
        if ($type === null || !in_array($typeName, DocumentType::uploadable(), true)) {
            throw new DomainRuleException('document_type_mismatch', 'This document type cannot be uploaded.');
        }
        // PLAN T11.5: an ID image is kept only after the uploader confirms the renter agreed to it being stored.
        if ($type === DocumentType::RenterId && !$consent) {
            throw ValidationFailed::fields(['consent' => 'required']);
        }
        if ($size > FileFormat::largestBytes()) {
            throw self::tooLarge(FileFormat::largestBytes());
        }
        $prepared = $this->sanitizer->prepare($path);
        try {
            if (!$type->accepts($prepared->format)) {
                throw new DomainRuleException(
                    'document_type_mismatch',
                    'This document type does not take this kind of file.',
                    ['type' => $type->value]
                );
            }
            if (max($size, $prepared->sizeBytes) > $prepared->format->maxBytes()) {
                throw self::tooLarge($prepared->format->maxBytes());
            }
            $this->checkStorage($prepared->sizeBytes);
            $key = $this->storage->store($this->accounts->publicId($this->context->accountId), $prepared->path);
        } finally {
            $this->sanitizer->discard($prepared);
        }
        try {
            return $this->work->run(function () use ($type, $prepared, $key, $clientName): array {
                $document = $this->documents->add(
                    $type,
                    $prepared,
                    $key,
                    DisplayName::clean($clientName),
                    $this->context->userId,
                    $this->clock->now()
                );
                $this->audit->record('document.uploaded', 'document', $document->id, [], [
                    'type' => $type->value,
                    'mime' => $prepared->format->value,
                    'size_bytes' => $prepared->sizeBytes,
                ], $type === DocumentType::RenterId ? ['storage_consent' => true] : []);
                return DocumentView::of($document);
            });
        } catch (Throwable $error) {
            $this->storage->delete($key);
            throw $error;
        }
    }

    private function checkStorage(int $bytes): void
    {
        $limit = $this->entitlements->limit(Entitlements::STORAGE_MB);
        if ($this->documents->bytesUsed() + $bytes > $limit * 1024 * 1024) {
            throw new DomainRuleException(
                'limit_reached',
                'The account has reached its storage limit.',
                ['key' => Entitlements::STORAGE_MB, 'limit' => $limit]
            );
        }
    }

    private static function tooLarge(int $limit): DomainRuleException
    {
        return new DomainRuleException('file_too_large', 'The file is too large.', ['max_bytes' => $limit]);
    }
}
