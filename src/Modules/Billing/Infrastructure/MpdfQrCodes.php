<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Application\ReceiptQrCodes;
use RentalManager\Vendor\Mpdf\QrCode\QrCode;

/**
 * QR codes from the Strauss-prefixed `mpdf/qrcode` encoder, at error correction level M. The SVG is drawn here, one
 * rectangle per run of dark modules in a row, so it needs neither GD nor SimpleXML, and mPDF reads it from a data URI.
 */
final class MpdfQrCodes implements ReceiptQrCodes
{
    public function svg(string $text): string
    {
        $code = new QrCode($text, 'M');
        $size = $code->getQrSize();
        $final = $code->getFinal();
        $rects = '';
        for ($y = 0; $y < $size; $y++) {
            $start = null;
            for ($x = 0; $x <= $size; $x++) {
                $dark = $x < $size && !empty($final[$x + $y * $size + 1]);
                if ($dark && $start === null) {
                    $start = $x;
                } elseif (!$dark && $start !== null) {
                    $rects .= '<rect x="' . $start . '" y="' . $y . '" width="' . ($x - $start) . '" height="1"/>';
                    $start = null;
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="' . $size . '" height="' . $size
            . '" viewBox="0 0 ' . $size . ' ' . $size . '" shape-rendering="crispEdges">'
            . '<rect x="0" y="0" width="' . $size . '" height="' . $size . '" fill="#ffffff"/>'
            . '<g fill="#000000">' . $rects . '</g></svg>';
    }
}
