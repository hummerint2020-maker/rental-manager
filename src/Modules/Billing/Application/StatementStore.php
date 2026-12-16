<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Modules\Billing\Domain\StatementAllocation;
use RentalManager\Modules\Billing\Domain\StatementCharge;

/** Reads what a renter statement is made of (PLAN T5.8), in the current account only. */
interface StatementStore
{
    /** @return list<StatementCharge> the renter's charges in `currency`, cancelled ones left out */
    public function charges(int $renterId, string $currency): array;

    /** @return list<StatementAllocation> every allocation of the renter's transactions in `currency`, reversed ones too */
    public function allocations(int $renterId, string $currency): array;
}
