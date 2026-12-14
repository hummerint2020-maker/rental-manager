<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;

/** A contract's opening balance (DOMAIN §6): arrears, the deposit already held and the renter's credit. */
final class ContractOpening
{
    /** @param list<OpeningArrear> $arrears */
    public function __construct(
        public readonly LocalDate $asOf,
        public readonly array $arrears,
        public readonly ?Money $depositHeld,
        public readonly ?Money $credit
    ) {
    }
}
