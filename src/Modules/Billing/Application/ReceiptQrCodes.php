<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/** Draws a QR code for the receipt PDF (PLAN T12.5). */
interface ReceiptQrCodes
{
    /**
     * A self-contained SVG image of the QR code for $text, with its quiet zone, drawn black on white; null when $text
     * is too long for the codes the plugin ships (the PDF then prints the link alone).
     */
    public function svg(string $text): ?string;
}
