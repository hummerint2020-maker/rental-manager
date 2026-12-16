<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Modules\Billing\Domain\LateFeeRule;

/** The late fee terms of the current account's contracts; Leasing keeps them (DOMAIN §13). */
interface LateFeeTerms
{
    /**
     * @param list<int> $contractIds
     * @return array<int, LateFeeRule> by contract id; an unknown contract is left out
     */
    public function of(array $contractIds): array;
}
