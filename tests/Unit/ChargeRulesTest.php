<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeDraft;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\ChargeType;

final class ChargeRulesTest extends TestCase
{
    public function testStateFollowsTheDueDateAndGraceDays(): void
    {
        $charge = $this->charge(ChargeType::Rent, 100000, 0, graceDays: 5);
        $cases = [
            '2026-02-28' => 'upcoming',
            '2026-03-01' => 'due',
            '2026-03-06' => 'due',
            '2026-03-07' => 'overdue',
        ];
        foreach ($cases as $today => $state) {
            self::assertSame($state, $charge->state(new LocalDate($today)), $today);
        }
        $charge->recordPaid(new Money(100000, 'EGP'));
        self::assertSame('settled', $charge->state(new LocalDate('2026-04-01')));
    }

    public function testPaymentsSettleAndReopenAChargeAndNeverExceedIt(): void
    {
        $charge = $this->charge(ChargeType::Rent, 100000, 0);
        $charge->recordPaid(new Money(40000, 'EGP'));
        self::assertSame(ChargeStatus::Open, $charge->status());
        self::assertTrue($charge->partiallyPaid());
        self::assertSame(60000, $charge->remaining()->amount);
        $charge->recordPaid(new Money(100000, 'EGP'));
        self::assertSame(ChargeStatus::Settled, $charge->status());
        self::assertFalse($charge->partiallyPaid());
        $charge->recordPaid(new Money(30000, 'EGP'));
        self::assertSame(ChargeStatus::Open, $charge->status(), 'A reversal reopens a settled charge.');
        $this->expectRule('allocation_exceeds_charge', static fn () => $charge->recordPaid(new Money(100001, 'EGP')));
    }

    public function testWaivingForgivesOnlyWhatIsLeftWithAReason(): void
    {
        $now = new DateTimeImmutable('2026-03-10 10:00:00');
        $charge = $this->charge(ChargeType::Utility, 50000, 20000);
        $this->expectRule('waive_reason_required', static fn () => $charge->waive('   ', $now));
        $charge->waive(' paid in cash to the old owner ', $now);
        self::assertSame(ChargeStatus::Waived, $charge->status());
        self::assertSame(30000, $charge->waived()?->amount);
        self::assertSame('paid in cash to the old owner', $charge->waiveReason());
        self::assertSame($now, $charge->closedAt());
        self::assertSame('waived', $charge->state(new LocalDate('2026-05-01')));
        $this->expectRule('charge_not_open', static fn () => $charge->waive('again', $now));
        $this->expectRule('charge_closed', static fn () => $charge->recordPaid(new Money(30000, 'EGP')));

        $deposit = $this->charge(ChargeType::Deposit, 50000, 0);
        $this->expectRule('deposit_not_waivable', static fn () => $deposit->waive('kind', $now));
        $settled = $this->charge(ChargeType::Rent, 50000, 50000);
        $this->expectRule('charge_not_open', static fn () => $settled->waive('nothing left', $now));
    }

    public function testOnlyUnpaidOpenChargesCanBeCancelled(): void
    {
        $now = new DateTimeImmutable('2026-03-10 10:00:00');
        $unpaid = $this->charge(ChargeType::Rent, 50000, 0);
        $unpaid->cancel($now);
        self::assertSame(ChargeStatus::Cancelled, $unpaid->status());
        foreach ([$this->charge(ChargeType::Rent, 50000, 1), $unpaid] as $charge) {
            self::assertFalse($charge->cancellable());
            $this->expectRule('charge_has_payments', static fn () => $charge->cancel($now));
        }
    }

    public function testShorteningKeepsThePeriodInsideAndNeverBelowWhatWasPaid(): void
    {
        $charge = $this->charge(ChargeType::Rent, 90000, 20000);
        $charge->shorten(new LocalDate('2026-03-10'), new Money(30000, 'EGP'));
        self::assertSame(['2026-03-10', 30000], [$charge->periodEnd()?->value, $charge->amount()->amount]);
        $after = new LocalDate('2026-04-01');
        $earlier = new LocalDate('2026-03-05');
        $this->expectRule('invalid_period', static fn () => $charge->shorten($after, self::egp(1)));
        $this->expectRule('invalid_amount', static fn () => $charge->shorten($earlier, self::egp(40000)));
        $this->expectRule(
            'charge_paid_beyond_period',
            static fn () => $charge->shorten(new LocalDate('2026-03-05'), new Money(10000, 'EGP'))
        );
        $charge->shorten(new LocalDate('2026-03-05'), new Money(20000, 'EGP'));
        self::assertSame(ChargeStatus::Settled, $charge->status(), 'Paid in full once the period got shorter.');
    }

    public function testAddableTypesAndDraftChecks(): void
    {
        self::assertSame(
            ['utility', 'maintenance', 'other', 'opening_balance'],
            array_values(array_map(
                static fn (ChargeType $type): string => $type->value,
                array_filter(ChargeType::cases(), static fn (ChargeType $type): bool => $type->addable())
            ))
        );
        $date = new LocalDate('2026-03-01');
        $invalid = [
            static fn () => new ChargeDraft(ChargeType::Rent, 1, 1, 1, $date, $date, $date, new Money(0, 'EGP'), 0),
            static fn () => new ChargeDraft(ChargeType::Rent, 1, 1, 1, $date, null, $date, new Money(1, 'EGP'), 0),
            static fn () => new ChargeDraft(
                ChargeType::Rent,
                1,
                1,
                1,
                new LocalDate('2026-03-02'),
                $date,
                $date,
                new Money(1, 'EGP'),
                0
            ),
            static fn () => new ChargeDraft(ChargeType::Other, 0, null, null, null, null, $date, self::egp(1), 0),
            static fn () => new ChargeDraft(ChargeType::Other, 1, null, null, null, null, $date, self::egp(1), -1),
        ];
        foreach ($invalid as $index => $make) {
            try {
                $make();
                self::fail('Draft ' . $index . ' should be refused.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    private function charge(ChargeType $type, int $amount, int $paid, int $graceDays = 0): Charge
    {
        $charge = new Charge(
            1,
            '01HZZZZZZZZZZZZZZZZZZZZZZZ',
            $type,
            ChargeStatus::Open,
            7,
            3,
            5,
            new LocalDate('2026-03-01'),
            new LocalDate('2026-03-31'),
            new LocalDate('2026-03-01'),
            new Money($amount, 'EGP'),
            new Money(0, 'EGP'),
            $graceDays,
            null
        );
        if ($paid > 0) {
            $charge->recordPaid(new Money($paid, 'EGP'));
        }
        return $charge;
    }

    private static function egp(int $amount): Money
    {
        return new Money($amount, 'EGP');
    }

    private function expectRule(string $code, callable $action): void
    {
        try {
            $action();
            self::fail('Expected ' . $code . '.');
        } catch (DomainRuleException $error) {
            self::assertSame($code, $error->errorCode());
        }
    }
}
