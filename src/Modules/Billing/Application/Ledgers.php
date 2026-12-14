<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\Ledger;
use RentalManager\Modules\Billing\Domain\Ledger\Transaction;
use RentalManager\Modules\Billing\Domain\TransactionDraft;

/**
 * Loads a ledger under row locks and stores what changed in it (DOMAIN §10, §11). Locks are always taken in the
 * same order, transactions by ascending id and then charges by ascending id, so two requests never wait on each
 * other in a circle. Everything runs inside the caller's unit of work.
 */
final class Ledgers
{
    public function __construct(
        private readonly TransactionStore $transactions,
        private readonly ChargeStore $charges,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /**
     * Locks the given transactions and charges, the charges the transactions already paid, and for a renter whose
     * credit matters, every transaction and open charge of that renter.
     *
     * @param list<int> $transactionIds
     * @param list<int> $chargeIds
     */
    public function open(array $transactionIds, array $chargeIds, ?int $renterId = null): Ledger
    {
        $transactions = $this->transactions->lock($transactionIds, $renterId);
        $ids = array_map(static fn (Transaction $transaction): int => $transaction->id, $transactions);
        $paid = array_map(
            static fn (Allocation $allocation): int => $allocation->chargeId,
            $this->transactions->liveAllocations($ids, [])
        );
        $charges = $this->charges->lock(array_merge($chargeIds, $paid), $renterId);
        $chargeIds = array_map(static fn (Charge $charge): int => $charge->id, $charges);
        return new Ledger(
            $transactions,
            $charges,
            $this->transactions->liveAllocations($ids, $chargeIds),
            $renterId === null ? [] : [$renterId]
        );
    }

    /** Posts a transaction in this unit of work and adds it to the ledger. */
    public function post(Ledger $ledger, TransactionDraft $draft): Transaction
    {
        $id = $this->transactions->post($draft, $this->context->userId, $this->clock->now());
        $transaction = $this->transactions->lock([$id])[0];
        $ledger->add($transaction);
        return $transaction;
    }

    /** Checks every invariant and stores the new and released allocations, charges and transaction statuses. */
    public function store(Ledger $ledger): void
    {
        $ledger->assertInvariants();
        $now = $this->clock->now();
        $actor = $this->context->userId;
        $this->transactions->storeAllocations($ledger->newAllocations(), $actor, $now);
        $this->transactions->release($ledger->releasedAllocations(), $now);
        foreach ($ledger->changedTransactions() as $transaction) {
            $this->transactions->saveStatus($transaction, $now);
        }
        foreach ($ledger->changedCharges() as $charge) {
            $this->charges->save($charge, $actor, $now);
        }
    }
}
