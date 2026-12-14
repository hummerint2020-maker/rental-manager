<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\ChargeType;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Ledger\AllocationLine;
use RentalManager\Modules\Billing\Domain\Ledger\Ledger;
use RentalManager\Modules\Billing\Domain\Ledger\Transaction;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Modules\Billing\Domain\TransactionStatus;

/**
 * PLAN T5.1: random payments, splits, credit use, refunds, waivers and reversals, checked after every step against
 * DOMAIN §10 computed independently here. A refused step must leave everything as it was.
 */
final class LedgerPropertyTest extends TestCase
{
    private const ITERATIONS = 500;
    private const RENTERS = [7, 8];

    /** @var list<Charge> */
    private array $charges = [];
    /** @var list<Transaction> */
    private array $transactions = [];
    private Ledger $ledger;
    private int $nextTransaction = 1;
    private int $nextAllocation = 1;
    private int $refused = 0;
    /** @var array<string, int> */
    private array $codes = [];
    private int $steps = 0;

    public function testRandomHistoriesKeepEveryInvariant(): void
    {
        for ($seed = 1; $seed <= self::ITERATIONS; $seed++) {
            mt_srand($seed);
            $this->scenario();
            $operations = mt_rand(8, 30);
            for ($step = 0; $step < $operations; $step++) {
                $before = $this->snapshot();
                try {
                    $this->randomStep();
                } catch (DomainRuleException $error) {
                    $this->refused++;
                    $this->codes[$error->errorCode()] = ($this->codes[$error->errorCode()] ?? 0) + 1;
                    self::assertSame($before, $this->snapshot(), 'A refused step changed something, seed ' . $seed);
                }
                $this->steps++;
                $this->ledger->assertInvariants();
                $this->checkIndependently($seed);
                if (mt_rand(0, 2) === 0) {
                    $this->reload();
                }
            }
        }
        self::assertGreaterThan(self::ITERATIONS * 8, $this->steps);
        self::assertGreaterThan(0, $this->refused, 'The random steps should also try what the rules refuse.');
        $expected = [
            'insufficient_credit', 'allocation_exceeds_charge', 'transaction_already_reversed', 'charge_closed',
        ];
        foreach ($expected as $code) {
            self::assertArrayHasKey($code, $this->codes, 'The random steps should reach ' . $code . '.');
        }
    }

    public function testFifoPaysTheOldestDueDateFirstAndLeavesTheRestAsCredit(): void
    {
        $this->charges = [
            $this->charge(3, 7, '2026-03-01', 50000),
            $this->charge(1, 7, '2026-04-01', 50000),
            $this->charge(2, 7, '2026-03-01', 50000),
        ];
        $this->transactions = [];
        $this->ledger = new Ledger([], $this->charges, [], [7]);
        $payment = $this->payment(7, 120000);
        $lines = $this->ledger->fifo($payment->id);
        self::assertSame([[2, 50000], [3, 50000], [1, 20000]], array_map(
            static fn (AllocationLine $line): array => [$line->chargeId, $line->amount->amount],
            $lines
        ));
        $this->ledger->allocateAll($payment->id, $lines);
        self::assertSame(0, $this->ledger->credit(7, 'EGP')->amount);
        $more = $this->payment(7, 50000);
        $this->ledger->allocateAll($more->id, $this->ledger->fifo($more->id));
        self::assertSame(20000, $this->ledger->credit(7, 'EGP')->amount, 'What no charge needs stays as credit.');
        self::assertSame(
            [ChargeStatus::Settled, ChargeStatus::Settled, ChargeStatus::Settled],
            array_map(static fn (Charge $charge): ChargeStatus => $charge->status(), $this->charges)
        );
    }

    public function testRefundedCreditCannotBeSpentOrReversedAgain(): void
    {
        $this->charges = [$this->charge(1, 7, '2026-03-01', 50000)];
        $this->transactions = [];
        $this->ledger = new Ledger([], $this->charges, [], [7]);
        $payment = $this->payment(7, 80000);
        $this->ledger->allocate($payment->id, new AllocationLine(1, new Money(50000, 'EGP')));
        $this->refund(7, 30000);
        self::assertSame(0, $this->ledger->credit(7, 'EGP')->amount);
        $this->expectRule('insufficient_credit', fn () => $this->ledger->useCredit(7, 1, new Money(1, 'EGP')));
        $this->expectRule('reversal_credit_refunded', fn () => $this->ledger->reverse($payment->id));
        $this->expectRule('insufficient_credit', fn () => $this->ledger->checkRefund(7, new Money(1, 'EGP')));
    }

    public function testReversalReopensChargesAndHappensOnce(): void
    {
        $this->charges = [$this->charge(1, 7, '2026-03-01', 50000), $this->charge(2, 7, '2026-04-01', 50000)];
        $this->transactions = [];
        $this->ledger = new Ledger([], $this->charges, [], [7]);
        $payment = $this->payment(7, 100000);
        $this->ledger->allocateAll($payment->id, $this->ledger->fifo($payment->id));
        self::assertSame(ChargeStatus::Settled, $this->charges[1]->status());
        $released = $this->ledger->reverse($payment->id);
        self::assertCount(2, $released);
        self::assertSame(ChargeStatus::Open, $this->charges[0]->status());
        self::assertSame(0, $this->charges[1]->paid()->amount);
        self::assertSame(TransactionStatus::Reversed, $payment->status());
        $this->expectRule('transaction_already_reversed', fn () => $this->ledger->reverse($payment->id));
        $this->expectRule('transaction_not_allocatable', fn () => $this->ledger->allocate(
            $payment->id,
            new AllocationLine(1, new Money(1, 'EGP'))
        ));
    }

    public function testAllocationsRefuseClosedChargesOtherRentersAndOtherCurrencies(): void
    {
        $waived = $this->charge(1, 7, '2026-03-01', 50000);
        $waived->waive('Gift', new DateTimeImmutable('2026-03-02'));
        $this->charges = [
            $waived,
            $this->charge(2, 8, '2026-03-01', 50000),
            $this->charge(3, 7, '2026-03-01', 50000, 'USD'),
            $this->charge(4, 7, '2026-03-01', 50000),
        ];
        $this->transactions = [];
        $this->ledger = new Ledger([], $this->charges, [], self::RENTERS);
        $payment = $this->payment(7, 100000);
        $this->expectRule('charge_closed', fn () => $this->line($payment, 1, 10));
        $this->expectRule('allocation_other_renter', fn () => $this->line($payment, 2, 10));
        $this->expectRule('currency_mismatch', fn () => $this->line($payment, 3, 10));
        $this->expectRule('allocation_exceeds_charge', fn () => $this->line($payment, 4, 50001));
        $this->expectRule('invalid_allocation', fn () => $this->line($payment, 4, 0));
        $this->expectRule('duplicate_allocation', fn () => $this->ledger->allocateAll($payment->id, [
            new AllocationLine(4, new Money(10, 'EGP')),
            new AllocationLine(4, new Money(10, 'EGP')),
        ]));
        $this->expectRule('charge_closed', fn () => $this->ledger->allocateAll($payment->id, [
            new AllocationLine(4, new Money(10, 'EGP')),
            new AllocationLine(1, new Money(10, 'EGP')),
        ]));
        self::assertSame(0, $this->charges[3]->paid()->amount, 'A refused split allocates nothing.');
        $this->expectRule('reversal_waived_charge', function () use ($payment): void {
            $fresh = $this->charge(5, 7, '2026-03-01', 50000);
            $this->charges[] = $fresh;
            $this->reload();
            $this->ledger->allocate($payment->id, new AllocationLine(5, new Money(10000, 'EGP')));
            $fresh->waive('Forgiven', new DateTimeImmutable('2026-03-03'));
            $this->ledger->reverse($payment->id);
        });
    }

    private function line(Transaction $payment, int $chargeId, int $amount): void
    {
        $this->ledger->allocate($payment->id, new AllocationLine($chargeId, new Money($amount, 'EGP')));
    }

    private function scenario(): void
    {
        $this->charges = [];
        $this->transactions = [];
        $this->nextTransaction = 1;
        $types = [ChargeType::Rent, ChargeType::Deposit, ChargeType::Utility, ChargeType::LateFee, ChargeType::Other];
        $count = mt_rand(1, 8);
        for ($id = 1; $id <= $count; $id++) {
            $charge = $this->charge(
                $id,
                self::RENTERS[mt_rand(0, 1)],
                sprintf('2026-%02d-%02d', mt_rand(1, 12), mt_rand(1, 28)),
                mt_rand(1, 20) * 5000,
                mt_rand(0, 9) === 0 ? 'USD' : 'EGP',
                $types[mt_rand(0, count($types) - 1)]
            );
            $this->charges[] = $charge;
        }
        $this->ledger = new Ledger([], $this->charges, [], self::RENTERS);
    }

    private function randomStep(): void
    {
        $renter = self::RENTERS[mt_rand(0, 1)];
        switch (mt_rand(0, 9)) {
            case 0:
            case 1:
            case 2:
                $payment = $this->payment($renter, mt_rand(0, 25) * 3000 + mt_rand(0, 1));
                $this->rollingBack(
                    fn () => $this->ledger->allocateAll($payment->id, $this->ledger->fifo($payment->id))
                );
                break;
            case 3:
            case 4:
                $payment = $this->payment($renter, mt_rand(1, 30) * 2500);
                $lines = [];
                foreach ($this->charges as $charge) {
                    if (mt_rand(0, 2) === 0) {
                        $lines[] = new AllocationLine(
                            $charge->id,
                            new Money(mt_rand(-1, 12) * 2500, mt_rand(0, 15) === 0 ? 'USD' : 'EGP')
                        );
                    }
                }
                $this->rollingBack(fn () => $this->ledger->allocateAll($payment->id, $lines));
                break;
            case 5:
                $charge = $this->charges[mt_rand(0, count($this->charges) - 1)];
                $this->ledger->useCredit($renter, $charge->id, new Money(mt_rand(0, 10) * 2500, 'EGP'));
                break;
            case 6:
                $amount = new Money(mt_rand(0, 10) * 2500, 'EGP');
                $this->ledger->checkRefund($renter, $amount);
                $this->refund($renter, $amount->amount);
                break;
            case 7:
            case 8:
                if ($this->transactions !== []) {
                    $this->ledger->reverse($this->transactions[mt_rand(0, count($this->transactions) - 1)]->id);
                }
                break;
            default:
                $this->charges[mt_rand(0, count($this->charges) - 1)]->waive(
                    'Forgiven',
                    new DateTimeImmutable('2026-06-01')
                );
        }
    }

    /** A refused split rolls back the payment it came with, as the unit of work does. */
    private function rollingBack(callable $split): void
    {
        try {
            $split();
        } catch (DomainRuleException $error) {
            array_pop($this->transactions);
            $this->reload();
            throw $error;
        }
    }

    /** Stores the work and loads it again, as the next request would. */
    private function reload(): void
    {
        $live = [];
        foreach ($this->ledger->liveAllocations() as $allocation) {
            $live[] = new Allocation(
                $allocation->id ?? $this->nextAllocation++,
                $allocation->transactionId,
                $allocation->chargeId,
                $allocation->amount
            );
        }
        $this->ledger = new Ledger($this->transactions, $this->charges, $live, self::RENTERS);
        self::assertSame([], $this->ledger->changedCharges(), 'Stored paid amounts match their allocations.');
    }

    private function checkIndependently(int $seed): void
    {
        $byTransaction = [];
        $byCharge = [];
        foreach ($this->ledger->liveAllocations() as $allocation) {
            self::assertGreaterThan(0, $allocation->amount->amount);
            $byTransaction[$allocation->transactionId] = ($byTransaction[$allocation->transactionId] ?? 0)
                + $allocation->amount->amount;
            $byCharge[$allocation->chargeId] = ($byCharge[$allocation->chargeId] ?? 0) + $allocation->amount->amount;
        }
        foreach ($this->transactions as $transaction) {
            $sum = $byTransaction[$transaction->id] ?? 0;
            self::assertLessThanOrEqual($transaction->amount->amount, $sum, 'seed ' . $seed);
            if (!$transaction->posted()) {
                self::assertSame(0, $sum, 'A reversed transaction keeps no live allocation (seed ' . $seed . ').');
            }
        }
        foreach ($this->charges as $charge) {
            $sum = $byCharge[$charge->id] ?? 0;
            self::assertSame($sum, $charge->paid()->amount, 'seed ' . $seed);
            self::assertLessThanOrEqual($charge->amount()->amount, $sum, 'seed ' . $seed);
            if ($charge->status() === ChargeStatus::Settled) {
                self::assertSame($charge->amount()->amount, $sum, 'seed ' . $seed);
            }
            if ($charge->status() === ChargeStatus::Open) {
                self::assertLessThan($charge->amount()->amount, $sum, 'seed ' . $seed);
            }
        }
        foreach (self::RENTERS as $renter) {
            $credit = 0;
            foreach ($this->transactions as $transaction) {
                if ($transaction->renterId !== $renter || !$transaction->posted()) {
                    continue;
                }
                $credit += $transaction->kind === TransactionKind::Refund
                    ? -$transaction->amount->amount
                    : $transaction->amount->amount - ($byTransaction[$transaction->id] ?? 0);
            }
            self::assertGreaterThanOrEqual(0, $credit, 'Credit never goes negative (seed ' . $seed . ').');
            self::assertSame($credit, $this->ledger->credit($renter, 'EGP')->amount, 'seed ' . $seed);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            'charges' => array_map(
                static fn (Charge $charge): string => $charge->status()->value . ':' . $charge->paid()->amount,
                $this->charges
            ),
            'transactions' => array_map(
                static fn (Transaction $transaction): string => $transaction->id . ':' . $transaction->status()->value,
                $this->transactions
            ),
            'allocations' => array_map(
                static fn (Allocation $allocation): string => $allocation->transactionId . '>' . $allocation->chargeId
                    . ':' . $allocation->amount->amount,
                $this->ledger->liveAllocations()
            ),
        ];
    }

    private function payment(int $renter, int $amount): Transaction
    {
        if ($amount <= 0) {
            throw new DomainRuleException('invalid_amount', 'A payment must be positive.');
        }
        $transaction = new Transaction(
            $this->nextTransaction++,
            'tx' . $this->nextTransaction,
            TransactionKind::Payment,
            TransactionDirection::In,
            TransactionStatus::Posted,
            $renter,
            null,
            new Money($amount, 'EGP'),
            new LocalDate('2026-05-01')
        );
        $this->transactions[] = $transaction;
        $this->ledger->add($transaction);
        return $transaction;
    }

    private function refund(int $renter, int $amount): void
    {
        $transaction = new Transaction(
            $this->nextTransaction++,
            'tx' . $this->nextTransaction,
            TransactionKind::Refund,
            TransactionDirection::Out,
            TransactionStatus::Posted,
            $renter,
            null,
            new Money($amount, 'EGP'),
            new LocalDate('2026-05-01')
        );
        $this->transactions[] = $transaction;
        $this->ledger->add($transaction);
    }

    private function charge(
        int $id,
        int $renter,
        string $due,
        int $amount,
        string $currency = 'EGP',
        ChargeType $type = ChargeType::Rent
    ): Charge {
        return new Charge(
            $id,
            'ch' . $id,
            $type,
            ChargeStatus::Open,
            $renter,
            1,
            1,
            null,
            null,
            new LocalDate($due),
            new Money($amount, $currency),
            new Money(0, $currency),
            0,
            null
        );
    }

    private function expectRule(string $code, callable $action): void
    {
        try {
            $action();
        } catch (DomainRuleException $error) {
            self::assertSame($code, $error->errorCode());
            return;
        }
        self::fail('Expected ' . $code);
    }
}
