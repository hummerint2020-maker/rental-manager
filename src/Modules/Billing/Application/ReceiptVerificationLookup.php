<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Modules\Billing\Domain\VerifiedReceipt;

/** Port: finds a receipt in any account by the hash of its verification token, the only key it accepts. */
interface ReceiptVerificationLookup
{
    public function byTokenHash(string $tokenHash): ?VerifiedReceipt;
}
