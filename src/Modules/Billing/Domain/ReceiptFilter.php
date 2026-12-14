<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

use RentalManager\Kernel\Time\LocalDate;

/** What the receipt register is narrowed to; every part is optional. */
final class ReceiptFilter
{
    public function __construct(
        public readonly ?int $renterId = null,
        public readonly ?ReceiptStatus $status = null,
        public readonly ?LocalDate $from = null,
        public readonly ?LocalDate $to = null,
        public readonly ?string $number = null
    ) {
    }
}
