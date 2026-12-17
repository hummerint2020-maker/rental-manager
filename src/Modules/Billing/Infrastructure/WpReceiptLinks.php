<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Application\ReceiptLinks;

/** The verification page lives in the app at /app/verify/{token} (PLAN T12.2). */
final class WpReceiptLinks implements ReceiptLinks
{
    public function verification(string $token): string
    {
        return home_url('/app/verify/' . rawurlencode($token));
    }
}
