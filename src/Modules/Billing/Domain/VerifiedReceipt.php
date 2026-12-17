<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** What the public verification lookup reads about one receipt (PLAN T12.2). */
final class VerifiedReceipt
{
    /** @param array<string, mixed> $snapshot */
    public function __construct(
        public readonly string $number,
        public readonly string $status,
        public readonly string $receivedOn,
        public readonly int $amount,
        public readonly string $currency,
        public readonly array $snapshot,
        public readonly ?string $voidedAt,
        public readonly ?string $replacedBy
    ) {
    }
}
