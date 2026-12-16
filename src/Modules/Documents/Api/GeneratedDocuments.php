<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Api;

/**
 * Files the plugin makes itself, such as `receipt_pdf` (DOMAIN §15), kept as attached documents so they are made
 * once and served again. `find` and `store` may not be called inside a Unit of Work: `store` writes the file first
 * and then runs its own short one for the row. `discard` runs inside the caller's.
 */
interface GeneratedDocuments
{
    /** The newest file of $type attached to the owner whose bytes are still stored, or null when there is none. */
    public function find(string $type, string $ownerType, int $ownerId): ?DocumentFile;

    /**
     * Keeps $contents as a new document of $type attached to the owner, visible to $renterId in the portal, and
     * drops earlier copies of that type whose files have gone missing. Only system-made types are accepted.
     */
    public function store(
        string $type,
        string $contents,
        string $name,
        string $ownerType,
        int $ownerId,
        ?int $renterId
    ): DocumentFile;

    /**
     * Drops every kept file of $type attached to the owner, so the next `find` misses and the file is made again.
     * Runs inside the caller's Unit of Work; if that rolls back, the rows come back without their files and `find`
     * still misses, which is safe.
     */
    public function discard(string $type, string $ownerType, int $ownerId): void;
}
