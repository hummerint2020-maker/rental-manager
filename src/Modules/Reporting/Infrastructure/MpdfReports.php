<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Infrastructure;

use RentalManager\Kernel\Health\PdfRenderer;
use RentalManager\Modules\Reporting\Application\ReportPdfRenderer;
use RuntimeException;

/** mPDF with the bundled IBM Plex Sans Arabic and no remote resources; works in a folder under uploads. */
final class MpdfReports implements ReportPdfRenderer
{
    public function __construct(private readonly PdfRenderer $pdf = new PdfRenderer())
    {
    }

    public function render(string $html, bool $rtl): string
    {
        $uploads = wp_upload_dir(null, false);
        if ($uploads['error'] || !wp_mkdir_p($uploads['basedir'])) {
            throw new RuntimeException('PDF workspace unavailable.');
        }
        return $this->pdf->html($uploads['basedir'], $html, $rtl);
    }
}
