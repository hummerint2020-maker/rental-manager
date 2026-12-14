<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\ApplicationError;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeLine;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Billing\Api\ContractChargeLinks;
use RentalManager\Modules\Billing\Application\Ledgers;
use RentalManager\Modules\Billing\Domain\TransactionDirection;
use RentalManager\Modules\Billing\Domain\TransactionDraft;
use RentalManager\Modules\Billing\Domain\TransactionKind;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;

/** PLAN T5.1: ledgers load under locks, store allocations and charge statuses, and stay inside their account. */
final class LedgersTest extends DatabaseTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $this->world = new World($this->db);
    }

    public function testAPaymentSettlesChargesFifoAndAReversalOpensThemAgain(): void
    {
        $refs = $this->schedule('a', 51);
        $renter = $this->world->a->renterId;
        $paymentId = $this->ledgers('a', function (Ledgers $ledgers) use ($renter): int {
            $ledger = $ledgers->open([], [], $renter);
            $payment = $ledgers->post($ledger, $this->payment($renter, 650000));
            $ledger->allocateAll($payment->id, $ledger->fifo($payment->id));
            $ledgers->store($ledger);
            return $payment->id;
        });
        self::assertSame(
            ['settled:500000', 'open:0', 'open:150000'],
            $this->chargeStates($refs),
            'March rent and the deposit share the oldest due date, so they come before April.'
        );
        self::assertSame(2, $this->rows('allocations', 'reversed_at IS NULL'));

        $this->ledgers('a', static function (Ledgers $ledgers) use ($paymentId): void {
            $ledger = $ledgers->open([$paymentId], []);
            $ledger->reverse($paymentId);
            $ledgers->store($ledger);
        });
        self::assertSame(['open:0', 'open:0', 'open:0'], $this->chargeStates($refs));
        self::assertSame(0, $this->rows('allocations', 'reversed_at IS NULL'));
        self::assertSame(2, $this->rows('allocations', 'reversed_at IS NOT NULL'), 'Released rows stay.');
        self::assertSame(1, $this->rows('transactions', "status = 'reversed'"));
    }

    public function testAStalePaidAmountIsRecalculatedFromAllocations(): void
    {
        $refs = $this->schedule('a', 52);
        $this->db->query($this->db->prepare(
            'UPDATE %i SET paid_amount_cache = 123, status = %s WHERE public_id = %s',
            $this->db->prefix . 'rm_charges',
            'open',
            $refs[0]->publicId
        ));
        $renter = $this->world->a->renterId;
        $this->ledgers('a', static function (Ledgers $ledgers) use ($renter): void {
            $ledgers->store($ledgers->open([], [], $renter));
        });
        self::assertSame(['open:0'], $this->chargeStates([$refs[0]]));
    }

    public function testOverpayingKeepsCreditAndOtherAccountsSeeNothing(): void
    {
        $this->schedule('a', 53);
        $renter = $this->world->a->renterId;
        $credit = $this->ledgers('a', function (Ledgers $ledgers) use ($renter): int {
            $ledger = $ledgers->open([], [], $renter);
            $payment = $ledgers->post($ledger, $this->payment($renter, 1600000));
            $ledger->allocateAll($payment->id, $ledger->fifo($payment->id));
            $ledgers->store($ledger);
            return $ledger->credit($renter, 'EGP')->amount;
        });
        self::assertSame(100000, $credit, 'Two rents and the deposit are 1,500,000; the rest is credit.');
        $other = $this->world->b->renterId;
        $seen = $this->ledgers('b', static function (Ledgers $ledgers) use ($other): array {
            $ledger = $ledgers->open([], [], $other);
            return [$ledger->charges(), $ledger->credit($other, 'EGP')->amount];
        });
        self::assertSame([[], 0], $seen);
        $this->expectCode('insufficient_credit', fn () => $this->ledgers(
            'a',
            static function (Ledgers $ledgers) use ($renter): void {
                $ledger = $ledgers->open([], [], $renter);
                $ledger->checkRefund($renter, new Money(100001, 'EGP'));
            }
        ));
    }

    /** @return list<ChargeRef> two rents and a deposit */
    private function schedule(string $account, int $contract): array
    {
        $world = $account === 'a' ? $this->world->a : $this->world->b;
        $links = new ContractChargeLinks($contract, $world->renterId, 9, 5);
        $scope = $this->scope($account);
        $work = $scope->get(UnitOfWork::class);
        $charges = $scope->get(ChargeScheduler::class);
        self::assertInstanceOf(UnitOfWork::class, $work);
        self::assertInstanceOf(ChargeScheduler::class, $charges);
        return $work->run(fn (): array => $charges->generateForContract($links, [
            $this->line('rent', '2026-03-01', '2026-03-31'),
            $this->line('rent', '2026-04-01', '2026-04-30'),
            $this->line('deposit', '2026-03-01', '2026-03-01'),
        ]));
    }

    private function line(string $type, string $start, string $end): ChargeLine
    {
        $first = new LocalDate($start);
        return new ChargeLine($type, $first, new LocalDate($end), $first, new Money(500000, 'EGP'));
    }

    private function payment(int $renter, int $amount): TransactionDraft
    {
        return new TransactionDraft(
            TransactionKind::Payment,
            TransactionDirection::In,
            $renter,
            null,
            new Money($amount, 'EGP'),
            new LocalDate('2026-03-05')
        );
    }

    /**
     * @template T
     * @param callable(Ledgers): T $action
     * @return T
     */
    private function ledgers(string $account, callable $action): mixed
    {
        $scope = $this->scope($account);
        $work = $scope->get(UnitOfWork::class);
        $ledgers = $scope->get(Ledgers::class);
        self::assertInstanceOf(UnitOfWork::class, $work);
        self::assertInstanceOf(Ledgers::class, $ledgers);
        return $work->run(static fn (): mixed => $action($ledgers));
    }

    /**
     * @param list<ChargeRef> $refs
     * @return list<string>
     */
    private function chargeStates(array $refs): array
    {
        return array_map(fn (ChargeRef $ref): string => implode(':', (array) $this->db->get_row($this->db->prepare(
            'SELECT status, paid_amount_cache FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_charges',
            $ref->publicId
        ), ARRAY_N)), $refs);
    }

    private function rows(string $table, string $where): int
    {
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed test conditions.
        return (int) $this->db->get_var(
            'SELECT COUNT(*) FROM ' . $this->db->prefix . 'rm_' . $table . ' WHERE ' . $where
        );
    }

    private function expectCode(string $code, callable $action): void
    {
        try {
            $action();
            self::fail('Expected ' . $code . '.');
        } catch (ApplicationError $error) {
            self::assertSame($code, $error->errorCode());
        }
    }

    private function scope(string $account): Container
    {
        $world = $account === 'a' ? $this->world->a : $this->world->b;
        $root = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $root);
        return $root->scope(new AccountContext($world->id, $world->user('owner'), null, 'owner', 'user'));
    }
}
