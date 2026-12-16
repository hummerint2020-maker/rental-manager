<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

use RentalManager\Modules\Documents\Api\DocumentFile;
use RentalManager\Modules\Documents\Api\GeneratedDocuments;
use RentalManager\Modules\Documents\Application\GenerateDocuments;
use RentalManager\Modules\Documents\Domain\DisplayName;
use RentalManager\Modules\Documents\Domain\Document;

/** Documents\Api\GeneratedDocuments for other modules, backed by the GenerateDocuments use cases. */
final class GeneratedFiles implements GeneratedDocuments
{
    public function __construct(private readonly GenerateDocuments $generate)
    {
    }

    public function find(string $type, string $ownerType, int $ownerId): ?DocumentFile
    {
        $found = $this->generate->find($type, $ownerType, $ownerId);
        return $found === null ? null : self::file($found);
    }

    public function store(
        string $type,
        string $contents,
        string $name,
        string $ownerType,
        int $ownerId,
        ?int $renterId
    ): DocumentFile {
        return self::file($this->generate->store($type, $contents, $name, $ownerType, $ownerId, $renterId));
    }

    public function discard(string $type, string $ownerType, int $ownerId): void
    {
        $this->generate->discard($type, $ownerType, $ownerId);
    }

    /** @param array{document: Document, stream: resource, size: int} $found */
    private static function file(array $found): DocumentFile
    {
        $document = $found['document'];
        return new DocumentFile(
            $document->publicId,
            $found['stream'],
            $found['size'],
            $document->format->value,
            DisplayName::download($document->name, $document->format)
        );
    }
}
