<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/** Port: the public address of a receipt's verification page (PLAN T12.1, T12.2). */
interface ReceiptLinks
{
    public function verification(string $token): string;
}
