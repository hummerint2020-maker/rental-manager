<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Domain;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** One amount the renter already owed when the contract was registered (DOMAIN §6, opening arrears). */
final class OpeningLine
{
    public function __construct(
        public readonly string $description,
        public readonly LocalDate $dueDate,
        public readonly Money $amount
    ) {
    }
}
