<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

/** Renders a report's self-contained HTML to PDF bytes with the bundled Arabic font. */
interface ReportPdfRenderer
{
    public function render(string $html, bool $rtl): string;
}
