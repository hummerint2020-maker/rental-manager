<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use DateTimeImmutable;
use RentalManager\Modules\Documents\Domain\Document;
use RentalManager\Modules\Documents\Domain\DocumentType;
use RentalManager\Modules\Documents\Domain\PreparedFile;

interface DocumentStore
{
    public function add(
        DocumentType $type,
        PreparedFile $file,
        string $storageKey,
        string $name,
        ?int $uploadedBy,
        DateTimeImmutable $now
    ): Document;

    public function find(string $publicId, bool $forUpdate = false): ?Document;

    /** Moves a pending document to its owner; returns false when it was no longer pending. */
    public function attach(
        Document $document,
        string $ownerType,
        int $ownerId,
        ?int $renterId,
        bool $internal,
        DateTimeImmutable $now
    ): bool;

    /** @return list<Document> */
    public function attachedTo(string $ownerType, int $ownerId): array;

    /**
     * Attached documents, newest first: every one for staff ($renterId null), or for a renter only theirs that are
     * not internal (DOMAIN §15). $types, when given, keeps only documents of those types.
     *
     * @param list<string>|null $types
     * @return array{list<Document>, int}
     */
    public function visible(?int $renterId, int $offset, int $limit, ?array $types = null): array;

    /** @return list<Document> pending documents created before $before, oldest first */
    public function stalePending(DateTimeImmutable $before, int $limit): array;

    public function remove(Document $document): void;

    /** Bytes of every document the account keeps, pending ones included. */
    public function bytesUsed(): int;
}
