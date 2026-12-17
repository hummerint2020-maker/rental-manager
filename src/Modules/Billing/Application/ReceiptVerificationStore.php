<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;

/** Port: the sealed verification token of each receipt of the context account (PLAN T12.1). */
interface ReceiptVerificationStore
{
    /** The receipt's sealed token, or null when it has none yet. */
    public function sealed(int $receiptId): ?string;

    /** Stores a token unless the receipt already has one; false when another request stored one first. */
    public function add(int $receiptId, string $tokenHash, string $tokenSealed, DateTimeImmutable $now): bool;
}
