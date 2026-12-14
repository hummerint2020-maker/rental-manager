<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use DateTimeInterface;
use RentalManager\Modules\Documents\Domain\Document;
use RentalManager\Modules\Documents\Domain\DisplayName;

/** What the API shows of a document: never its storage key, checksum or internal ids. */
final class DocumentView
{
    /** @return array<string, mixed> */
    public static function of(Document $document): array
    {
        return [
            'id' => $document->publicId,
            'type' => $document->type->value,
            'status' => $document->status->value,
            'name' => DisplayName::download($document->name, $document->format),
            'mime' => $document->format->value,
            'size_bytes' => $document->sizeBytes,
            'sensitive' => $document->type->sensitive(),
            'internal' => $document->internal,
            'created_at' => $document->createdAt->format(DateTimeInterface::ATOM),
            'attached_at' => $document->attachedAt?->format(DateTimeInterface::ATOM),
        ];
    }
}
