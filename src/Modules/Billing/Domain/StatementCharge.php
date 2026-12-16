<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Time\LocalDate;

/** A charge as the renter statement reads it (PLAN T5.8). Amounts are minor units of the statement's currency. */
final class StatementCharge
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $type,
        public readonly ?string $periodStart,
        public readonly ?string $periodEnd,
        public readonly LocalDate $dueDate,
        public readonly int $amount,
        public readonly ?string $description,
        public readonly int $waived = 0,
        public readonly ?DateTimeImmutable $waivedAt = null,
        public readonly ?string $waiveReason = null
    ) {
    }
}
