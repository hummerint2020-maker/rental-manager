<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Ledger;

use InvalidArgumentException;
use RentalManager\Kernel\Money\Money;

/** How much of a transaction should go to one charge, before the ledger checks it. */
final class AllocationLine
{
    public function __construct(public readonly int $chargeId, public readonly Money $amount)
    {
        if ($chargeId < 1) {
            throw new InvalidArgumentException('An allocation line needs a charge id.');
        }
    }
}
