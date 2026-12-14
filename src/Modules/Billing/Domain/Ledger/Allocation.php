<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Ledger;

use RentalManager\Kernel\Money\Money;

/** The part of a transaction that went to one charge. A new one has no id until it is stored. */
final class Allocation
{
    private bool $released = false;

    public function __construct(
        public readonly ?int $id,
        public readonly int $transactionId,
        public readonly int $chargeId,
        public readonly Money $amount
    ) {
    }

    public function released(): bool
    {
        return $this->released;
    }

    /** A reversal releases the allocation; the row stays with its reversed_at time. */
    public function release(): void
    {
        $this->released = true;
    }
}
