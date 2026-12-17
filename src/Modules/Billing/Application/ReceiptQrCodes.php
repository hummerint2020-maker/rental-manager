<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/** Draws a QR code for the receipt PDF (PLAN T12.5). */
interface ReceiptQrCodes
{
    /** A self-contained SVG image of the QR code for $text, with its quiet zone, drawn black on white. */
    public function svg(string $text): string;
}
