<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use DateTimeZone;
use RentalManager\Kernel\Clock\SystemClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Errors\ApplicationError;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Api\ChargeRef;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Leasing\Api\Query\RenterContracts;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;
use RentalManager\Modules\Leasing\Application\ContractLifecycle;
use RentalManager\Modules\Leasing\Domain\Contract;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;

final class ContractLifecycleTest extends DatabaseTestCase
{
    private World $world;
    private LocalDate $today;
    /** @var array{id: int, public_id: string} */
    private array $unit;
    /** @var array{id: int, public_id: string} */
    private array $renter;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $this->world = new World($this->db);
        $this->today = (new SystemClock())->today(new DateTimeZone('Africa/Cairo'));
        $this->unit = $this->row('units', $this->world->a->id, [
            'name' => 'Flat 1',
            'type' => 'apartment',
            'availability_flag' => 'available',
        ]);
        $this->renter = $this->row('renters', $this->world->a->id, [
            'party_type' => 'individual',
            'full_name' => 'Mona',
        ]);
    }

    public function testADraftIsCheckedFieldByField(): void
    {
        $other = $this->row('units', $this->world->b->id, [
            'name' => 'B',
            'type' => 'shop',
            'availability_flag' => 'available',
        ]);
        try {
            $this->lifecycle()->create([
                'unit_id' => $other['public_id'],
                'start_date' => '2026-03-01',
                'end_date' => '2026-02-01',
                'rent_amount' => 0,
                'frequency' => 2,
                'grace_days' => 100,
            ]);
            self::fail('The draft should be refused.');
        } catch (ValidationFailed $error) {
            self::assertEquals([
                'unit_id' => 'not_found',
                'renter_id' => 'required',
                'grace_days' => 'not_allowed',
                'end_date' => 'before_start',
                'rent_amount' => 'not_positive',
                'frequency' => 'not_allowed',
            ], $error->details()['fields']);
        }
        $draft = $this->draft($this->months(1), $this->months(13)->addDays(-1));
        self::assertSame('draft', $draft->status()->value);
        self::assertSame(0, $this->countCharges());
        $updated = $this->lifecycle()->update($draft->publicId, ['rent_amount' => 600000]);
        self::assertSame(600000, $updated->terms()->rent->amount);
        self::assertSame(1, $this->audits('contract.updated'));
    }

    public function testActivationStoresTheChargesAndHoldsTheUnit(): void
    {
        $draft = $this->draft($this->months(-2), $this->months(10)->addDays(-1), ['deposit_amount' => 1000000]);
        self::assertCount(13, $this->lifecycle()->preview($draft->publicId));
        self::assertSame(0, $this->countCharges(), 'A preview stores nothing.');
        $active = $this->lifecycle()->activate($draft->publicId);
        self::assertSame('active', $active->status()->value);
        self::assertSame('current', $active->state($this->today));
        $charges = $this->charges($active);
        self::assertCount(13, $charges);
        self::assertSame(['deposit', 'rent'], array_values(array_unique(array_map(
            static fn (ChargeRef $charge): string => $charge->type,
            $charges
        ))));
        self::assertSame(1, $this->audits('contract.activated'));
        self::assertSame([$this->unit['id'] => UnitOccupancy::RENTED], $this->occupancy()->occupied());
        self::assertTrue($this->occupancy()->hasActiveContract($this->unit['id']));
        self::assertSame([$this->unit['id']], $this->occupancy()->unitsOfRenter($this->renter['id']));
        $contracts = $this->scope('a')->get(RenterContracts::class);
        self::assertInstanceOf(RenterContracts::class, $contracts);
        self::assertTrue($contracts->renterHasActiveContract($this->renter['id']));
        $this->expectCode('contract_not_draft', fn () => $this->lifecycle()->activate($draft->publicId));
        $this->expectCode('not_found', fn () => $this->lifecycle('b')->activate($draft->publicId));
    }

    public function testOverlappingContractsCannotBothBeActive(): void
    {
        $first = $this->draft($this->months(1), $this->months(7)->addDays(-1));
        $overlap = $this->draft($this->months(6), $this->months(12)->addDays(-1));
        $after = $this->draft($this->months(7), $this->months(13)->addDays(-1));
        $this->lifecycle()->activate($first->publicId);
        self::assertSame([$this->unit['id'] => UnitOccupancy::RESERVED], $this->occupancy()->occupied());
        $this->expectCode('contract_overlap', fn () => $this->lifecycle()->activate($overlap->publicId));
        self::assertSame('draft', $this->lifecycle()->load($overlap->publicId)->status()->value);
        self::assertSame(6, $this->countCharges(), 'The refused activation stored no charges.');
        self::assertSame('active', $this->lifecycle()->activate($after->publicId)->status()->value);
    }

    public function testTerminationCancelsUnpaidFutureRentAndProratesItsPeriod(): void
    {
        $start = $this->months(-1)->withDayClamped(1);
        $draft = $this->draft($start, $start->addMonthsClamped(12)->addDays(-1), [
            'rent_amount' => 300000,
            'deposit_amount' => 500000,
        ]);
        $contract = $this->lifecycle()->activate($draft->publicId);
        $paidLater = $start->addMonthsClamped(5);
        $this->db->query($this->db->prepare(
            'UPDATE %i SET paid_amount_cache = 100000 WHERE contract_id = %d AND period_start = %s',
            $this->db->prefix . 'rm_charges',
            $contract->id,
            $paidLater->value
        ));
        $on = $start->addMonthsClamped(2)->addDays(9);
        $terminated = $this->lifecycle()->terminate($contract->publicId, $on->value);
        self::assertSame(
            ['terminated', $on->value],
            [$terminated->status()->value, $terminated->terminationDate()?->value]
        );
        $byStart = [];
        foreach ($this->charges($terminated) as $charge) {
            $byStart[$charge->type . ' ' . $charge->periodStart?->value] = $charge;
        }
        $period = $byStart['rent ' . $start->addMonthsClamped(2)->value];
        $full = $start->addMonthsClamped(2)->daysUntil($start->addMonthsClamped(3));
        self::assertSame($on->value, $period->periodEnd?->value);
        self::assertSame((int) round(3000 * 10 / $full) * 100, $period->amount->amount);
        self::assertSame('open', $byStart['rent ' . $start->value]->status);
        self::assertSame('cancelled', $byStart['rent ' . $start->addMonthsClamped(3)->value]->status);
        self::assertSame('open', $byStart['rent ' . $paidLater->value]->status, 'A paid charge stays.');
        self::assertSame('open', $byStart['deposit ' . $start->value]->status, 'The deposit stays.');
        self::assertSame(1, $this->audits('contract.terminated'));
        $this->expectCode(
            'contract_not_active',
            fn () => $this->lifecycle()->terminate($contract->publicId, $on->value)
        );
    }

    public function testTerminationIsRefusedWhenMoreWasPaidThanThePeriodCosts(): void
    {
        $start = $this->months(-1)->withDayClamped(1);
        $contract = $this->lifecycle()->activate(
            $this->draft($start, $start->addMonthsClamped(6)->addDays(-1), ['rent_amount' => 300000])->publicId
        );
        $this->db->query($this->db->prepare(
            'UPDATE %i SET paid_amount_cache = 300000, status = %s WHERE contract_id = %d AND period_start = %s',
            $this->db->prefix . 'rm_charges',
            'settled',
            $contract->id,
            $start->addMonthsClamped(1)->value
        ));
        $this->expectCode('charge_paid_beyond_period', fn () => $this->lifecycle()->terminate(
            $contract->publicId,
            $start->addMonthsClamped(1)->addDays(3)->value
        ));
        self::assertSame('active', $this->lifecycle()->load($contract->publicId)->status()->value);
    }

    public function testClosingDiscardingAndRenewing(): void
    {
        $past = $this->lifecycle()->activate(
            $this->draft($this->months(-12), $this->months(0)->addDays(-1), ['deposit_amount' => 400000])->publicId
        );
        self::assertSame('expired', $past->state($this->today));
        $current = $this->draft($this->months(0), $this->months(12)->addDays(-1));
        $this->expectCode('contract_not_draft', fn () => $this->lifecycle()->discard($past->publicId));
        self::assertSame('discarded', $this->lifecycle()->discard($current->publicId)->status()->value);

        $renewal = $this->lifecycle()->renew($past->publicId, [
            'start_date' => $this->months(0)->value,
            'end_date' => $this->months(12)->addDays(-1)->value,
            'rent_amount' => 550000,
            'frequency' => 1,
        ], true);
        self::assertSame($past->id, $renewal->renewsContractId);
        self::assertTrue($renewal->terms()->depositCarriedOver);
        self::assertSame(400000, $renewal->terms()->deposit->amount);
        $this->expectCode('contract_already_renewed', fn () => $this->lifecycle()->renew($past->publicId, [], false));

        $closed = $this->lifecycle()->close($past->publicId);
        self::assertSame('ended', $closed->status()->value);
        $active = $this->lifecycle()->activate($renewal->publicId);
        self::assertSame(['rent'], array_values(array_unique(array_map(
            static fn (ChargeRef $charge): string => $charge->type,
            $this->charges($active)
        ))), 'A kept deposit makes no new deposit charge.');
        self::assertSame(1, (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE from_contract_id = %d AND to_contract_id = %d',
            $this->db->prefix . 'rm_deposit_transfers',
            $past->id,
            $active->id
        )));
        $this->expectCode('contract_not_finished', fn () => $this->lifecycle()->close($active->publicId));
    }

    /** @param array<string, mixed> $extra */
    private function draft(LocalDate $start, LocalDate $end, array $extra = []): Contract
    {
        return $this->lifecycle()->create($extra + [
            'unit_id' => $this->unit['public_id'],
            'renter_id' => $this->renter['public_id'],
            'start_date' => $start->value,
            'end_date' => $end->value,
            'rent_amount' => 500000,
            'frequency' => 1,
        ]);
    }

    private function months(int $count): LocalDate
    {
        return $this->today->addMonthsClamped($count);
    }

    /** @return list<ChargeRef> */
    private function charges(Contract $contract): array
    {
        $charges = $this->scope('a')->get(ChargeScheduler::class);
        self::assertInstanceOf(ChargeScheduler::class, $charges);
        return $charges->chargesOf($contract->id);
    }

    private function countCharges(): int
    {
        return (int) $this->db->get_var(
            $this->db->prepare('SELECT COUNT(*) FROM %i', $this->db->prefix . 'rm_charges')
        );
    }

    private function audits(string $action): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE action = %s',
            $this->db->prefix . 'rm_audit_log',
            $action
        ));
    }

    private function occupancy(): UnitOccupancy
    {
        $occupancy = $this->scope('a')->get(UnitOccupancy::class);
        self::assertInstanceOf(UnitOccupancy::class, $occupancy);
        return $occupancy;
    }

    private function lifecycle(string $account = 'a'): ContractLifecycle
    {
        $lifecycle = $this->scope($account)->get(ContractLifecycle::class);
        self::assertInstanceOf(ContractLifecycle::class, $lifecycle);
        return $lifecycle;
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

    /**
     * @param array<string, string> $values
     * @return array{id: int, public_id: string}
     */
    private function row(string $table, int $account, array $values): array
    {
        $publicId = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_' . $table, $values + [
            'account_id' => $account,
            'public_id' => $publicId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return ['id' => (int) $this->db->insert_id, 'public_id' => $publicId];
    }

    private function scope(string $account): Container
    {
        $world = $account === 'a' ? $this->world->a : $this->world->b;
        $root = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $root);
        return $root->scope(new AccountContext($world->id, $world->user('owner'), null, 'owner', 'user'));
    }
}
