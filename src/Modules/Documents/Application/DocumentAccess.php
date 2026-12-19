<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Domain\Document;
use RentalManager\Modules\Documents\Domain\DocumentType;

/**
 * Owners and managers see every document of the account; an accountant sees only payment proofs and expense
 * invoices, which they need to check the books (Ahmed, 2026-12-19); a renter sees only what DOMAIN §15 allows.
 * Anything else is a 404.
 */
final class DocumentAccess
{
    /** The document types an accountant may open. */
    public const ACCOUNTANT_TYPES = [DocumentType::PaymentProof, DocumentType::ExpenseInvoice];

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
        if ($this->context->role === 'accountant' && !in_array($document->type, self::ACCOUNTANT_TYPES, true)) {
            throw new NotFound('not_found', 'Document not found.');
        }
        return $document;
    }

    /** @return array{list<array<string, mixed>>, int} the documents the caller may see, newest first */
    public function list(int $offset, int $limit): array
    {
        $renter = $this->context->role === 'renter' ? ($this->context->renterId ?? 0) : null;
        $types = $this->context->role === 'accountant'
            ? array_map(static fn (DocumentType $type): string => $type->value, self::ACCOUNTANT_TYPES)
            : null;
        [$documents, $total] = $this->documents->visible($renter, $offset, $limit, $types);
        return [array_map(DocumentView::of(...), $documents), $total];
    }
}
