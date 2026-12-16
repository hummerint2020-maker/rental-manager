<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Time\LocalDate;

/**
 * One allocation with the transaction it came from, as the renter statement reads it (PLAN T5.8). Times are UTC;
 * `reversedAt` is set once the transaction was reversed.
 */
final class StatementAllocation
{
    public function __construct(
        public readonly int $id,
        public readonly int $transactionId,
        public readonly string $transactionPublicId,
        public readonly string $kind,
        public readonly LocalDate $receivedOn,
        public readonly DateTimeImmutable $transactionCreatedAt,
        public readonly ?string $method,
        public readonly ?string $reference,
        public readonly int $chargeId,
        public readonly int $amount,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?DateTimeImmutable $reversedAt = null
    ) {
    }
}
