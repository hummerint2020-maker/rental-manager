<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Paper\AccountLogos;
use RentalManager\Modules\Billing\Domain\ReceiptStatus;
use RentalManager\Modules\Documents\Api\DocumentFile;
use RentalManager\Modules\Documents\Api\GeneratedDocuments;

/**
 * GET /receipts/{id}/pdf (PLAN T5.4). The PDF is made from the snapshot the first time it is asked for, outside
 * any database transaction, and kept as a `receipt_pdf` document attached to the receipt. If that file has gone
 * missing it is made again. With `receipts.qr` it prints the check link and its QR code (PLAN T12.5); the link is
 * asked for before the cache, as the first time a receipt gets its token any PDF kept from before is dropped.
 */
final class ReceiptPdfs
{
    public const DOCUMENT_TYPE = 'receipt_pdf';
    public const OWNER_TYPE = 'receipt';

    public function __construct(
        private readonly ReceiptReads $reads,
        private readonly ReceiptPdfRenderer $renderer,
        private readonly GeneratedDocuments $documents,
        private readonly ReceiptVerifications $verifications,
        private readonly ReceiptQrCodes $qrCodes,
        private readonly AccountLogos $logos
    ) {
    }

    public function __invoke(string $publicId): DocumentFile
    {
        $receipt = $this->reads->visible($publicId);
        $link = $this->verifications->link($receipt);
        $cached = $this->documents->find(self::DOCUMENT_TYPE, self::OWNER_TYPE, $receipt->id);
        if ($cached !== null) {
            return $cached;
        }
        $snapshot = $receipt->snapshot;
        $issuer = is_array($snapshot['issuer'] ?? null) ? $snapshot['issuer'] : [];
        $logo = $this->logos->picture(is_string($issuer['logo'] ?? null) ? $issuer['logo'] : null);
        $pdf = $this->renderer->render(
            ReceiptHtml::render(
                $snapshot,
                $receipt->status() === ReceiptStatus::Voided,
                $link === null ? null : ['url' => $link, 'qr_svg' => $this->qrCodes->svg($link)],
                $logo?->forPaper()
            ),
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
