<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** A charge as other modules see it. */
final class ChargeRef
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $type,
        public readonly string $status,
        public readonly ?LocalDate $periodStart,
        public readonly ?LocalDate $periodEnd,
        public readonly LocalDate $dueDate,
        public readonly Money $amount,
        public readonly Money $paid,
        public readonly ?string $description
    ) {
    }
}
