<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Api;

/**
 * How other modules claim an uploaded document (DOMAIN §15: upload → pending, attach → attached). Call it inside
 * your own Unit of Work so the attach commits or rolls back with your change; it opens none of its own.
 */
interface DocumentLinker
{
    /**
     * Attaches a pending document of the current account to an owner entity. `renterId` names the renter who may
     * see it in the portal; `internal` hides it from renters even then. Attaching again to the same owner is a
     * no-op; a document attached elsewhere is a 409 `document_already_attached`, an unknown one a 404.
     * `type` insists on one document type (422 `document_type_mismatch` otherwise); `uploadedBy` accepts only a
     * document that user uploaded, and treats anyone else's as unknown (404), so a renter can't claim another
     * person's upload by its id.
     */
    public function attach(
        string $documentId,
        string $ownerType,
        int $ownerId,
        ?int $renterId = null,
        bool $internal = false,
        ?string $type = null,
        ?int $uploadedBy = null
    ): DocumentRef;

    /** @return list<DocumentRef> */
    public function attachedTo(string $ownerType, int $ownerId): array;
}
