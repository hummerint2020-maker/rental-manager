<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Money\Money;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\Transaction;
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

    public function find(string $publicId): ?Transaction;

    public function byId(int $id): ?Transaction;

    /**
     * Locks the given transactions and, when a renter is given, every transaction of that renter, in ascending id
     * order.
     *
     * @param list<int> $ids
     * @return list<Transaction>
     */
    public function lock(array $ids, ?int $ofRenter = null): array;

    /**
     * Live allocations of any of the given transactions or charges.
     *
     * @param list<int> $transactionIds
     * @param list<int> $chargeIds
     * @return list<Allocation>
     */
    public function liveAllocations(array $transactionIds, array $chargeIds): array;

    /**
     * Every allocation of the transaction, live and released, oldest first.
     *
     * @return list<Allocation>
     */
    public function allocationsOf(int $transactionId): array;

    /**
     * Every transaction of the renter, without locks, for reading credit.
     *
     * @return list<Transaction>
     */
    public function ofRenter(int $renterId): array;

    /** @param list<Allocation> $allocations */
    public function storeAllocations(array $allocations, ?int $createdBy, DateTimeImmutable $now): void;

    /** @param list<Allocation> $allocations stored allocations a reversal released */
    public function release(array $allocations, DateTimeImmutable $now): void;

    public function saveStatus(Transaction $transaction, DateTimeImmutable $now): void;
}
