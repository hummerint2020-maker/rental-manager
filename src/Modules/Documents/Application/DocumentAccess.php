<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Domain\Document;

/** Staff see every document of the account; a renter sees only what DOMAIN §15 allows. Anything else is a 404. */
final class DocumentAccess
{
    public function __construct(private readonly DocumentStore $documents, private readonly AccountContext $context)
    {
    }

    public function load(string $publicId): Document
    {
        $document = $this->documents->find($publicId);
        if ($document === null) {
            throw new NotFound('not_found', 'Document not found.');
        }
        if ($this->context->role === 'renter') {
            $renter = $this->context->renterId;
            if ($renter === null || !$document->visibleToRenter($renter)) {
                throw new NotFound('not_found', 'Document not found.');
            }
        }
        return $document;
    }
}
