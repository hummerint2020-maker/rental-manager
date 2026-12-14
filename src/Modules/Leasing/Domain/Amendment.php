<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** A rent change of an active contract from an effective date (DOMAIN §6, amendment). */
final class Amendment
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $contractId,
        public readonly LocalDate $effectiveDate,
        public readonly Money $rent,
        public readonly int $chargesReplaced,
        public readonly DateTimeImmutable $createdAt
    ) {
    }
}
