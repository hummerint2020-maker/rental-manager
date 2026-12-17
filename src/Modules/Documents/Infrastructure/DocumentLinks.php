<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

use RentalManager\Kernel\Entitlements\StorageMeter;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Documents\Api\DocumentRef;
use RentalManager\Modules\Documents\Api\StorageUsage;
use RentalManager\Modules\Documents\Application\LinkDocuments;
use RentalManager\Modules\Documents\Domain\Document;

/** Documents\Api for other modules, backed by the LinkDocuments use cases. */
final class DocumentLinks implements DocumentLinker, StorageUsage, StorageMeter
{
    public function __construct(private readonly LinkDocuments $links)
    {
    }

    public function attach(
        string $documentId,
        string $ownerType,
        int $ownerId,
        ?int $renterId = null,
        bool $internal = false,
        ?string $type = null,
        ?int $uploadedBy = null
    ): DocumentRef {
        return self::ref(
            $this->links->attach($documentId, $ownerType, $ownerId, $renterId, $internal, $type, $uploadedBy)
        );
    }

    public function attachedTo(string $ownerType, int $ownerId): array
    {
        return array_map(self::ref(...), $this->links->attachedTo($ownerType, $ownerId));
    }

    public function bytesUsed(): int
    {
        return $this->links->bytesUsed();
    }

    public function used(): int
    {
        return $this->links->bytesUsed();
    }

    private static function ref(Document $document): DocumentRef
    {
        return new DocumentRef(
            $document->publicId,
            $document->type->value,
            $document->status->value,
            $document->type->sensitive(),
            $document->internal,
            $document->ownerType,
            $document->ownerId
        );
    }
}
