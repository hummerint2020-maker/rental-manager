<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/** Turns receipt HTML into PDF bytes (PLAN T5.4). Called outside any Unit of Work, as rendering is slow. */
interface ReceiptPdfRenderer
{
    public function render(string $html, bool $rtl): string;
}
