<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Modules\Billing\Domain\ReceiptStatus;
use RentalManager\Modules\Documents\Api\DocumentFile;
use RentalManager\Modules\Documents\Api\GeneratedDocuments;

/**
 * GET /receipts/{id}/pdf (PLAN T5.4). The PDF is made from the snapshot the first time it is asked for, outside
 * any database transaction, and kept as a `receipt_pdf` document attached to the receipt. If that file has gone
 * missing it is made again.
 */
final class ReceiptPdfs
{
    public const DOCUMENT_TYPE = 'receipt_pdf';
    public const OWNER_TYPE = 'receipt';

    public function __construct(
        private readonly ReceiptReads $reads,
        private readonly ReceiptPdfRenderer $renderer,
        private readonly GeneratedDocuments $documents
    ) {
    }

    public function __invoke(string $publicId): DocumentFile
    {
        $receipt = $this->reads->visible($publicId);
        $cached = $this->documents->find(self::DOCUMENT_TYPE, self::OWNER_TYPE, $receipt->id);
        if ($cached !== null) {
            return $cached;
        }
        $snapshot = $receipt->snapshot;
        $pdf = $this->renderer->render(
            ReceiptHtml::render($snapshot, $receipt->status() === ReceiptStatus::Voided),
            ReceiptHtml::locale($snapshot) === 'ar'
        );
        return $this->documents->store(
            self::DOCUMENT_TYPE,
            $pdf,
            $receipt->number,
            self::OWNER_TYPE,
            $receipt->id,
            $receipt->renterId
        );
    }
}
