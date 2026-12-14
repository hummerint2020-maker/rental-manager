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
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;

final class ChargeLedgerTest extends DatabaseTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $this->world = new World($this->db);
    }

    public function testAContractPeriodHoldsOneLiveChargeUntilItIsCancelled(): void
    {
        $links = $this->links('a', 41);
        $refs = $this->charges('a', fn (ChargeScheduler $charges): array => $charges->generateForContract($links, [
            $this->rent('2026-03-01', '2026-03-31', 500000),
            $this->rent('2026-04-01', '2026-04-30', 500000),
            $this->line('deposit', '2026-03-01', '2026-03-01', 500000),
        ]));
        self::assertCount(3, $refs);
        self::assertSame(
            ['rent', 'rent', 'deposit'],
            array_map(static fn (ChargeRef $ref): string => $ref->type, $refs)
        );
        self::assertSame(1, $this->auditCount('charges.generated'));
        self::assertSame('5', $this->db->get_var($this->db->prepare(
            'SELECT MIN(grace_days) FROM %i WHERE account_id = %d',
            $this->table(),
            $this->world->a->id
        )));

        $this->expectCode('charge_already_exists', fn () => $this->charges(
            'a',
            fn (ChargeScheduler $charges): array => $charges->generateForContract(
                $links,
                [$this->rent('2026-04-01', '2026-04-30', 450000)]
            )
        ));

        $cancelled = $this->charges(
            'a',
            static fn (ChargeScheduler $charges): array => $charges->cancelFutureUnpaid(
                41,
                new LocalDate('2026-03-15'),
                ['rent']
            )
        );
        self::assertSame(['2026-04-01'], array_map(
            static fn (ChargeRef $ref): ?string => $ref->periodStart?->value,
            $cancelled
        ));
        self::assertSame(1, $this->auditCount('charges.cancelled'));

        $again = $this->charges('a', fn (ChargeScheduler $charges): array => $charges->generateForContract(
            $links,
            [$this->rent('2026-04-01', '2026-04-30', 450000)]
        ));
        self::assertSame(450000, $again[0]->amount->amount, 'A cancelled period can be generated again.');
        $statuses = array_map(
            static fn (ChargeRef $ref): string => $ref->type . ':' . $ref->status,
            $this->charges('a', static fn (ChargeScheduler $charges): array => $charges->chargesOf(41))
        );
        self::assertSame(['rent:open', 'rent:cancelled', 'deposit:open', 'rent:open'], $statuses);
    }

    public function testAddingAndWaivingCharges(): void
    {
        $links = $this->links('a', 42);
        $water = $this->charges('a', fn (ChargeScheduler $charges): ChargeRef => $charges->addCharge(
            $links,
            'utility',
            $this->egp(12000),
            new LocalDate('2026-03-10'),
            'Water, February'
        ));
        self::assertSame(['utility', 'open', 'Water, February'], [$water->type, $water->status, $water->description]);
        self::assertSame(1, $this->auditCount('charge.added'));

        $this->expectCode('charge_type_not_addable', fn () => $this->charges(
            'a',
            fn (ChargeScheduler $charges): ChargeRef => $charges->addCharge(
                $links,
                'rent',
                $this->egp(1),
                new LocalDate('2026-03-10'),
                null
            )
        ));
        $this->expectCode('invalid_charge_type', fn () => $this->charges(
            'a',
            fn (ChargeScheduler $charges): ChargeRef => $charges->addCharge(
                $links,
                'parking',
                $this->egp(1),
                new LocalDate('2026-03-10'),
                null
            )
        ));

        $this->expectCode('not_found', fn () => $this->charges(
            'b',
            static fn (ChargeScheduler $charges): ChargeRef => $charges->waive($water->publicId, 'Not yours')
        ));
        $waived = $this->charges(
            'a',
            static fn (ChargeScheduler $charges): ChargeRef => $charges->waive($water->publicId, 'Meter was broken')
        );
        self::assertSame('waived', $waived->status);
        self::assertSame(1, $this->auditCount('charge.waived'));
        $this->expectCode('charge_not_open', fn () => $this->charges(
            'a',
            static fn (ChargeScheduler $charges): ChargeRef => $charges->waive($water->publicId, 'Twice')
        ));
    }

    public function testChargesStayInsideTheirAccount(): void
    {
        $this->charges('a', fn (ChargeScheduler $charges): array => $charges->generateForContract(
            $this->links('a', 43),
            [$this->rent('2026-03-01', '2026-03-31', 500000)]
        ));
        self::assertSame([], $this->contractCharges('b', 43));
        self::assertSame([], $this->charges(
            'b',
            static fn (ChargeScheduler $charges): array => $charges->cancelFutureUnpaid(43, new LocalDate('2026-01-01'))
        ));
        $same = $this->charges('b', fn (ChargeScheduler $charges): array => $charges->generateForContract(
            $this->links('b', 43),
            [$this->rent('2026-03-01', '2026-03-31', 500000)]
        ));
        self::assertCount(1, $same, 'The unique key is per account.');
        self::assertCount(1, $this->contractCharges('a', 43));
    }

    /**
     * @template T
     * @param callable(ChargeScheduler): T $action
     * @return T
     */
    private function charges(string $account, callable $action): mixed
    {
        $scope = $this->scope($account);
        $work = $scope->get(UnitOfWork::class);
        $charges = $scope->get(ChargeScheduler::class);
        self::assertInstanceOf(UnitOfWork::class, $work);
        self::assertInstanceOf(ChargeScheduler::class, $charges);
        return $work->run(static fn (): mixed => $action($charges));
    }

    /** @return list<ChargeRef> */
    private function contractCharges(string $account, int $contract): array
    {
        return $this->charges($account, static fn (ChargeScheduler $charges): array => $charges->chargesOf($contract));
    }

    private function links(string $account, int $contract): ContractChargeLinks
    {
        $world = $account === 'a' ? $this->world->a : $this->world->b;
        return new ContractChargeLinks($contract, $world->renterId, 9, 5);
    }

    private function rent(string $start, string $end, int $amount): ChargeLine
    {
        return $this->line('rent', $start, $end, $amount);
    }

    private function line(string $type, string $start, string $end, int $amount): ChargeLine
    {
        $first = new LocalDate($start);
        return new ChargeLine($type, $first, new LocalDate($end), $first, $this->egp($amount));
    }

    private function egp(int $amount): Money
    {
        return new Money($amount, 'EGP');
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

    private function auditCount(string $action): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE action = %s',
            $this->db->prefix . 'rm_audit_log',
            $action
        ));
    }

    private function table(): string
    {
        return $this->db->prefix . 'rm_charges';
    }

    private function scope(string $account): Container
    {
        $world = $account === 'a' ? $this->world->a : $this->world->b;
        $root = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $root);
        return $root->scope(new AccountContext($world->id, $world->user('owner'), null, 'owner', 'user'));
    }
}
