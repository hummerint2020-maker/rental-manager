<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Money\Money;
use RentalManager\Modules\Billing\Domain\TransactionDraft;

/** Transactions and allocations of the current account. Writes run inside the caller's unit of work. */
interface TransactionStore
{
    /** Posts the transaction and returns its id. */
    public function post(TransactionDraft $draft, ?int $createdBy, DateTimeImmutable $now): int;

    /** Records that part of a transaction went to a charge. */
    public function allocate(
        int $transactionId,
        int $chargeId,
        Money $amount,
        ?int $createdBy,
        DateTimeImmutable $now
    ): void;
}
