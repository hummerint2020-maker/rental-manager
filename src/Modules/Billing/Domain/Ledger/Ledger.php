<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain\Ledger;

use InvalidArgumentException;
use LogicException;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\TransactionDirection;

/**
 * Locked transactions, charges and their live allocations, with the money rules of DOMAIN §10 and §11:
 *
 * - the live allocations of a transaction never add up to more than its amount;
 * - the live allocations of a charge add up to its paid amount, which never exceeds the charge;
 * - an allocation is positive, in the currency of both its transaction and its charge, between a transaction and
 *   a charge of the same renter, and never goes to a waived or cancelled charge;
 * - a renter's credit, Σ unallocated money of posted incoming transactions − Σ posted credit refunds, is never
 *   negative; a deposit refund, which is tied to its contract, is not a credit refund.
 *
 * The caller loads every live allocation of the loaded transactions and charges, and for credit every transaction
 * of the renter (the renter is then "complete"). Changes are collected for the caller to store in the same unit of
 * work.
 */
final class Ledger
{
    /** @var array<int, Transaction> */
    private array $transactions = [];
    /** @var array<int, Charge> */
    private array $charges = [];
    /** @var list<Allocation> */
    private array $allocations = [];
    /** @var array<int, true> */
    private array $complete = [];
    /** @var array<int, true> */
    private array $fresh = [];
    /** @var array<int, true> */
    private array $changedCharges = [];
    /** @var array<int, true> */
    private array $changedTransactions = [];

    /**
     * @param list<Transaction> $transactions
     * @param list<Charge> $charges
     * @param list<Allocation> $allocations live allocations touching any of them
     * @param list<int> $completeRenters renters whose every transaction is loaded
     */
    public function __construct(array $transactions, array $charges, array $allocations, array $completeRenters = [])
    {
        foreach ($transactions as $transaction) {
            $this->transactions[$transaction->id] = $transaction;
        }
        foreach ($charges as $charge) {
            $this->charges[$charge->id] = $charge;
        }
        foreach ($allocations as $allocation) {
            if ($allocation->released()) {
                throw new InvalidArgumentException('Only live allocations are loaded into a ledger.');
            }
            $this->allocations[] = $allocation;
        }
        foreach ($completeRenters as $renterId) {
            $this->complete[$renterId] = true;
        }
        $this->recalculate();
    }

    public function transaction(int $id): Transaction
    {
        return $this->transactions[$id] ?? throw new LogicException('Transaction ' . $id . ' is not loaded.');
    }

    public function charge(int $id): Charge
    {
        return $this->charges[$id] ?? throw new LogicException('Charge ' . $id . ' is not loaded.');
    }

    /** @return list<Charge> */
    public function charges(): array
    {
        return array_values($this->charges);
    }

    /** Adds a transaction posted in this unit of work. */
    public function add(Transaction $transaction): void
    {
        if (isset($this->transactions[$transaction->id])) {
            throw new LogicException('Transaction ' . $transaction->id . ' is already loaded.');
        }
        $this->transactions[$transaction->id] = $transaction;
        $this->fresh[$transaction->id] = true;
    }

    /** What the transaction has not yet put towards a charge. */
    public function unallocated(int $transactionId): Money
    {
        $transaction = $this->transaction($transactionId);
        if (!$transaction->posted() || !$transaction->carriesAllocations()) {
            return new Money(0, $transaction->amount->currency);
        }
        return $transaction->amount->sub($this->allocatedFrom($transactionId));
    }

    public function allocatedFrom(int $transactionId): Money
    {
        $sum = new Money(0, $this->transaction($transactionId)->amount->currency);
        foreach ($this->live() as $allocation) {
            if ($allocation->transactionId === $transactionId) {
                $sum = $sum->add($allocation->amount);
            }
        }
        return $sum;
    }

    /** The renter's credit (DOMAIN §10), per currency. */
    public function credit(int $renterId, string $currency): Money
    {
        if (!isset($this->complete[$renterId])) {
            throw new LogicException('Every transaction of renter ' . $renterId . ' must be loaded for credit.');
        }
        $credit = new Money(0, $currency);
        foreach ($this->transactions as $transaction) {
            if ($transaction->renterId !== $renterId || $transaction->amount->currency !== $currency) {
                continue;
            }
            if ($transaction->posted() && $transaction->carriesAllocations()) {
                $credit = $credit->add($this->unallocated($transaction->id));
            } elseif ($transaction->posted() && $transaction->refundsCredit()) {
                $credit = $credit->sub($transaction->amount);
            }
        }
        return $credit;
    }

    /**
     * The deposit held for the given contracts (DOMAIN §12): what live allocations paid on their loaded deposit
     * charges, less posted deposit applications and deposit refunds tied to them. The caller loads every deposit
     * charge of the contracts and every transaction of the renter.
     *
     * @param list<int> $contractIds
     */
    public function heldDeposit(int $renterId, array $contractIds, string $currency): Money
    {
        if (!isset($this->complete[$renterId])) {
            throw new LogicException('Every transaction of renter ' . $renterId . ' must be loaded for a deposit.');
        }
        $held = new Money(0, $currency);
        foreach ($this->live() as $allocation) {
            $charge = $this->charges[$allocation->chargeId] ?? null;
            if (
                $charge !== null && $charge->type === ChargeType::Deposit && $charge->renterId === $renterId
                && in_array($charge->contractId, $contractIds, true)
                && $allocation->amount->currency === $currency
            ) {
                $held = $held->add($allocation->amount);
            }
        }
        foreach ($this->transactions as $transaction) {
            if (
                $transaction->renterId === $renterId && $transaction->posted() && $transaction->drawsDeposit()
                && in_array($transaction->contractId, $contractIds, true)
                && $transaction->amount->currency === $currency
            ) {
                $held = $held->sub($transaction->amount);
            }
        }
        return $held;
    }

    /** Puts part of a transaction towards a charge. */
    public function allocate(int $transactionId, AllocationLine $line): Allocation
    {
        $charge = $this->charges[$line->chargeId] ?? null;
        $this->check($this->transaction($transactionId), $charge, $line->amount, $this->spendable($transactionId));
        $allocation = new Allocation(null, $transactionId, $charge->id, $line->amount);
        $charge->recordPaid($charge->paid()->add($line->amount));
        $this->allocations[] = $allocation;
        $this->changedCharges[$charge->id] = true;
        return $allocation;
    }

    /**
     * Puts several lines of one transaction towards charges, all or none.
     *
     * @param list<AllocationLine> $lines
     * @return list<Allocation>
     */
    public function allocateAll(int $transactionId, array $lines): array
    {
        $this->checkLines($transactionId, $lines);
        return array_map(fn (AllocationLine $line): Allocation => $this->allocate($transactionId, $line), $lines);
    }

    /**
     * The default split of what is left on the transaction over the loaded open charges of its renter.
     *
     * @return list<AllocationLine>
     */
    public function fifo(int $transactionId, ?Money $cap = null): array
    {
        $transaction = $this->transaction($transactionId);
        $available = $this->unallocated($transactionId);
        if ($cap !== null && $cap->compare($available) < 0) {
            $available = $cap;
        }
        $own = array_values(array_filter(
            $this->charges,
            static fn (Charge $charge): bool => $charge->renterId === $transaction->renterId
        ));
        return FifoAllocator::lines($available, $own);
    }

    /**
     * Puts the renter's credit towards a charge (DOMAIN §10, PLAN T5.6): new allocations on the oldest transactions
     * that still have money left, never more than the renter's credit.
     *
     * @return list<Allocation>
     */
    public function useCredit(int $renterId, int $chargeId, Money $amount): array
    {
        if ($amount->amount <= 0) {
            throw new DomainRuleException('invalid_allocation', 'An allocation must be a positive amount.');
        }
        if ($amount->compare($this->credit($renterId, $amount->currency)) > 0) {
            throw new DomainRuleException('insufficient_credit', 'The renter does not have this much credit.');
        }
        $charge = $this->charges[$chargeId] ?? null;
        // Checked with the whole amount first, so that a failure leaves nothing half allocated.
        $this->checkCharge($charge, $amount, $renterId);
        $ids = array_keys($this->transactions);
        sort($ids);
        $made = [];
        $left = $amount;
        foreach ($ids as $id) {
            $transaction = $this->transactions[$id];
            if ($left->amount === 0) {
                break;
            }
            if ($transaction->renterId !== $renterId || $transaction->amount->currency !== $amount->currency) {
                continue;
            }
            $free = $this->unallocated($id);
            if ($free->amount <= 0) {
                continue;
            }
            $take = $free->compare($left) < 0 ? $free : $left;
            $made[] = $this->allocate($id, new AllocationLine($chargeId, $take));
            $left = $left->sub($take);
        }
        if ($left->amount !== 0) {
            // Refunds can leave a transaction with money that is not the renter's credit any more; credit was
            // checked above, so this means the loaded transactions disagree with it.
            throw new LogicException('Credit could not be found on the renter\'s transactions.');
        }
        $this->assertCredit($renterId, $amount->currency);
        return $made;
    }

    /** Checks that the renter has this much credit to pay back; the caller then posts the refund and adds it. */
    public function checkRefund(int $renterId, Money $amount): void
    {
        if ($amount->amount <= 0) {
            throw new DomainRuleException('invalid_amount', 'A refund must be a positive amount.');
        }
        if ($amount->compare($this->credit($renterId, $amount->currency)) > 0) {
            throw new DomainRuleException('insufficient_credit', 'The renter does not have this much credit.');
        }
    }

    /**
     * Reverses a transaction (DOMAIN §11): it stops counting, its allocations are released and the charges they
     * paid open again. Refused when it would take back money already refunded as credit, or when one of its charges
     * was waived since.
     *
     * @return list<Allocation> the released allocations
     */
    public function reverse(int $transactionId): array
    {
        $transaction = $this->transaction($transactionId);
        $mine = array_values(array_filter(
            $this->live(),
            static fn (Allocation $allocation): bool => $allocation->transactionId === $transactionId
        ));
        foreach ($mine as $allocation) {
            if ($this->charge($allocation->chargeId)->status() === ChargeStatus::Waived) {
                throw new DomainRuleException(
                    'reversal_waived_charge',
                    'A charge this payment went to was waived since. It cannot be reversed.'
                );
            }
        }
        if (
            $transaction->posted() && $transaction->carriesAllocations()
            && isset($this->complete[$transaction->renterId])
            && $this->unallocated($transactionId)->compare(
                $this->credit($transaction->renterId, $transaction->amount->currency)
            ) > 0
        ) {
            throw new DomainRuleException(
                'reversal_credit_refunded',
                'Part of this payment was already refunded to the renter as credit.'
            );
        }
        $transaction->markReversed();
        $this->changedTransactions[$transactionId] = true;
        foreach ($mine as $allocation) {
            $allocation->release();
            $charge = $this->charge($allocation->chargeId);
            $charge->recordPaid($charge->paid()->sub($allocation->amount));
            $this->changedCharges[$charge->id] = true;
        }
        return $mine;
    }

    /** @return list<Allocation> allocations made in this unit of work */
    public function newAllocations(): array
    {
        return array_values(array_filter(
            $this->allocations,
            static fn (Allocation $allocation): bool => $allocation->id === null && !$allocation->released()
        ));
    }

    /** @return list<Allocation> stored allocations released in this unit of work */
    public function releasedAllocations(): array
    {
        return array_values(array_filter(
            $this->allocations,
            static fn (Allocation $allocation): bool => $allocation->id !== null && $allocation->released()
        ));
    }

    /** @return list<Charge> charges whose paid amount or status changed */
    public function changedCharges(): array
    {
        return array_values(array_map(fn (int $id): Charge => $this->charges[$id], array_keys($this->changedCharges)));
    }

    /** @return list<Transaction> transactions whose status changed */
    public function changedTransactions(): array
    {
        return array_values(array_map(
            fn (int $id): Transaction => $this->transactions[$id],
            array_keys($this->changedTransactions)
        ));
    }

    /** @return list<Allocation> */
    public function liveAllocations(): array
    {
        return $this->live();
    }

    /**
     * Checks every invariant over what is loaded; run before storing. A failure is a bug or bad data, never a
     * user error, so it is not a domain rule.
     */
    public function assertInvariants(): void
    {
        $byTransaction = [];
        $byCharge = [];
        foreach ($this->live() as $allocation) {
            $transaction = $this->transactions[$allocation->transactionId] ?? null;
            $charge = $this->charges[$allocation->chargeId] ?? null;
            if ($allocation->amount->amount <= 0) {
                throw new LogicException('An allocation is not positive.');
            }
            if ($transaction !== null) {
                if (!$transaction->posted() || !$transaction->carriesAllocations()) {
                    throw new LogicException('A live allocation hangs on a transaction that cannot carry it.');
                }
                if ($transaction->amount->currency !== $allocation->amount->currency) {
                    throw new LogicException('An allocation and its transaction differ in currency.');
                }
                $byTransaction[$transaction->id] = ($byTransaction[$transaction->id] ?? 0)
                    + $allocation->amount->amount;
            }
            if ($charge !== null) {
                if ($charge->amount()->currency !== $allocation->amount->currency) {
                    throw new LogicException('An allocation and its charge differ in currency.');
                }
                if ($transaction !== null && $transaction->renterId !== $charge->renterId) {
                    throw new LogicException('An allocation joins two renters.');
                }
                $byCharge[$charge->id] = ($byCharge[$charge->id] ?? 0) + $allocation->amount->amount;
            }
        }
        foreach ($byTransaction as $id => $sum) {
            if ($sum > $this->transactions[$id]->amount->amount) {
                throw new LogicException('Transaction ' . $id . ' is allocated beyond its amount.');
            }
        }
        foreach ($this->charges as $id => $charge) {
            $sum = $byCharge[$id] ?? 0;
            if ($sum !== $charge->paid()->amount || $sum > $charge->amount()->amount) {
                throw new LogicException('Charge ' . $id . ' disagrees with its allocations.');
            }
            $amount = $charge->amount()->amount;
            $wrong = match ($charge->status()) {
                ChargeStatus::Settled => $sum !== $amount,
                ChargeStatus::Open => $sum >= $amount,
                ChargeStatus::Cancelled => $sum !== 0,
                ChargeStatus::Waived => false,
            };
            if ($wrong) {
                throw new LogicException('Charge ' . $id . ' has the wrong status for what was paid.');
            }
        }
        foreach (array_keys($this->complete) as $renterId) {
            foreach ($this->currencies($renterId) as $currency) {
                $this->assertCredit($renterId, $currency);
            }
        }
    }

    /** @param list<AllocationLine> $lines */
    private function checkLines(int $transactionId, array $lines): void
    {
        $transaction = $this->transaction($transactionId);
        $seen = [];
        $left = $this->spendable($transactionId);
        foreach ($lines as $line) {
            if (isset($seen[$line->chargeId])) {
                throw new DomainRuleException('duplicate_allocation', 'Each charge appears once in a split.');
            }
            $seen[$line->chargeId] = true;
            $this->check($transaction, $this->charges[$line->chargeId] ?? null, $line->amount, $left);
            $left = $left->sub($line->amount);
        }
    }

    /**
     * What may still be put towards charges from this transaction. Money left on an older transaction is the
     * renter's credit, and some of it may have been refunded since, so it is capped by the credit; that needs every
     * transaction of the renter. A transaction posted in this unit of work brings its own money.
     */
    private function spendable(int $transactionId): Money
    {
        $transaction = $this->transaction($transactionId);
        $free = $this->unallocated($transactionId);
        if (isset($this->complete[$transaction->renterId])) {
            $credit = $this->credit($transaction->renterId, $free->currency);
            return $credit->compare($free) < 0 ? $credit : $free;
        }
        if (!isset($this->fresh[$transactionId])) {
            throw new LogicException('Allocating older money needs every transaction of the renter loaded.');
        }
        return $free;
    }

    /** Every rule an allocation must meet, checked before anything changes. */
    private function check(Transaction $transaction, ?Charge $charge, Money $amount, Money $available): void
    {
        if ($amount->currency !== $transaction->amount->currency) {
            throw new DomainRuleException(
                'currency_mismatch',
                'An allocation, its payment and its charge share one currency.'
            );
        }
        if (!$transaction->posted() || !$transaction->carriesAllocations()) {
            throw new DomainRuleException(
                'transaction_not_allocatable',
                'This transaction cannot be put towards charges.'
            );
        }
        $this->checkCharge($charge, $amount, $transaction->renterId);
        if ($amount->compare($available) > 0) {
            throw new DomainRuleException('allocation_exceeds_transaction', 'The split is more than the payment.');
        }
    }

    /** @phpstan-assert Charge $charge */
    private function checkCharge(?Charge $charge, Money $amount, int $renterId): void
    {
        if ($charge === null) {
            throw new DomainRuleException('charge_not_found', 'A charge in the split was not found.');
        }
        if ($amount->amount <= 0) {
            throw new DomainRuleException('invalid_allocation', 'An allocation must be a positive amount.');
        }
        if ($amount->currency !== $charge->amount()->currency) {
            throw new DomainRuleException(
                'currency_mismatch',
                'An allocation, its payment and its charge share one currency.'
            );
        }
        if ($charge->renterId !== $renterId) {
            throw new DomainRuleException(
                'allocation_other_renter',
                'A payment only goes to charges of its own renter.'
            );
        }
        if ($this->closed($charge)) {
            throw new DomainRuleException('charge_closed', 'Nothing can be paid on a waived or cancelled charge.');
        }
        if ($amount->compare($charge->remaining()) > 0) {
            throw new DomainRuleException('allocation_exceeds_charge', 'A charge cannot be paid beyond its amount.');
        }
    }

    private function assertCredit(int $renterId, string $currency): void
    {
        if ($this->credit($renterId, $currency)->amount < 0) {
            throw new LogicException('Renter ' . $renterId . ' has negative credit.');
        }
    }

    /** @return list<string> */
    private function currencies(int $renterId): array
    {
        $found = [];
        foreach ($this->transactions as $transaction) {
            if ($transaction->renterId === $renterId) {
                $found[$transaction->amount->currency] = true;
            }
        }
        return array_keys($found);
    }

    private function closed(Charge $charge): bool
    {
        return in_array($charge->status(), [ChargeStatus::Waived, ChargeStatus::Cancelled], true);
    }

    /** @return list<Allocation> */
    private function live(): array
    {
        return array_values(array_filter(
            $this->allocations,
            static fn (Allocation $allocation): bool => !$allocation->released()
        ));
    }

    /** Brings each charge's cached paid amount in line with its loaded allocations (status recalculation). */
    private function recalculate(): void
    {
        $sums = [];
        foreach ($this->allocations as $allocation) {
            if (isset($this->charges[$allocation->chargeId])) {
                $sums[$allocation->chargeId] = ($sums[$allocation->chargeId] ?? 0) + $allocation->amount->amount;
            }
        }
        foreach ($this->charges as $id => $charge) {
            $sum = new Money($sums[$id] ?? 0, $charge->amount()->currency);
            if ($sum->compare($charge->paid()) !== 0) {
                $charge->recordPaid($sum);
                $this->changedCharges[$id] = true;
            }
        }
    }
}
