<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Application\ContractInput;
use RentalManager\Modules\Leasing\Domain\Contract;
use RentalManager\Modules\Leasing\Domain\ContractStatus;
use RentalManager\Modules\Leasing\Domain\ContractTerms;
use RentalManager\Modules\Leasing\Domain\LateFeeType;

final class ContractRulesTest extends TestCase
{
    public function testDerivedStatesOfAnActiveContract(): void
    {
        $contract = $this->contract(ContractStatus::Active);
        $cases = [
            '2025-12-31' => 'upcoming',
            '2026-01-01' => 'current',
            '2026-10-31' => 'current',
            '2026-11-01' => 'expiring',
            '2026-12-31' => 'expiring',
            '2027-01-01' => 'expired',
        ];
        foreach ($cases as $today => $state) {
            self::assertSame($state, $contract->state(new LocalDate($today)), $today);
        }
        foreach (['draft', 'ended', 'terminated', 'discarded'] as $status) {
            $contract = $this->contract(ContractStatus::from($status));
            self::assertSame($status, $contract->state(new LocalDate('2026-06-01')));
        }
    }

    public function testDraftsChangeAndActivateOnlyOnce(): void
    {
        $now = new DateTimeImmutable('2026-01-01 08:00:00');
        $contract = $this->contract(ContractStatus::Draft);
        $contract->revise($this->terms(rent: 600000));
        self::assertSame(600000, $contract->terms()->rent->amount);
        $contract->activate($now);
        self::assertSame(ContractStatus::Active, $contract->status());
        self::assertSame($now, $contract->activatedAt());
        $this->expectRule('contract_not_draft', fn () => $contract->revise($this->terms()));
        $this->expectRule('contract_not_draft', static fn () => $contract->activate($now));
        $this->expectRule('contract_not_draft', static fn () => $contract->discard($now));
        $draft = $this->contract(ContractStatus::Draft);
        $draft->discard($now);
        self::assertSame(ContractStatus::Discarded, $draft->status());
    }

    public function testARenewalStaysOnItsUnit(): void
    {
        $renewal = new Contract(2, 'renewal', $this->terms(), ContractStatus::Draft, 1);
        $this->expectRule('renewal_unit_fixed', fn () => $renewal->revise($this->terms(unit: 8)));
        self::assertTrue($this->contract(ContractStatus::Active)->renewable());
        self::assertTrue($this->contract(ContractStatus::Ended)->renewable());
        self::assertFalse($this->contract(ContractStatus::Terminated)->renewable());
        self::assertFalse($this->contract(ContractStatus::Draft)->renewable());
    }

    public function testTerminationFallsInsideTheContract(): void
    {
        $now = new DateTimeImmutable('2026-06-01 08:00:00');
        $contract = $this->contract(ContractStatus::Active);
        foreach (['2025-12-31', '2027-01-01'] as $outside) {
            $day = new LocalDate($outside);
            $this->expectRule('invalid_termination_date', static fn () => $contract->terminate($day, $now));
        }
        $contract->terminate(new LocalDate('2026-06-15'), $now);
        self::assertSame(ContractStatus::Terminated, $contract->status());
        self::assertSame('2026-06-15', $contract->effectiveEnd()->value);
        $later = new LocalDate('2026-06-20');
        $this->expectRule('contract_not_active', static fn () => $contract->terminate($later, $now));
        $this->expectRule('contract_not_active', fn () => $this->contract(ContractStatus::Draft)->terminate(
            new LocalDate('2026-06-20'),
            $now
        ));
    }

    public function testClosingWaitsForTheEndDate(): void
    {
        $now = new DateTimeImmutable('2027-01-01 08:00:00');
        $contract = $this->contract(ContractStatus::Active);
        $lastDay = new LocalDate('2026-12-31');
        $this->expectRule('contract_not_finished', static fn () => $contract->close($lastDay, $now));
        $contract->close(new LocalDate('2027-01-01'), $now);
        self::assertSame(ContractStatus::Ended, $contract->status());
        self::assertSame('2026-12-31', $contract->effectiveEnd()->value);
    }

    public function testTermsErrors(): void
    {
        self::assertSame([], $this->terms()->errors());
        $bad = new ContractTerms(
            7,
            3,
            new LocalDate('2026-01-01'),
            new LocalDate('2026-12-31'),
            null,
            new Money(500000, 'EGP'),
            1,
            null,
            91,
            LateFeeType::Percent,
            10001,
            'none',
            0,
            new Money(0, 'EGP'),
            false,
            str_repeat('a', ContractTerms::TERMS_MAX + 1)
        );
        self::assertSame(
            ['grace_days' => 'not_allowed', 'late_fee_value' => 'invalid', 'terms' => 'too_long'],
            $bad->errors()
        );
    }

    public function testInputIsReadWithDefaultsAndFieldErrors(): void
    {
        [$terms, $errors] = ContractInput::read([
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'rent_amount' => '500000',
            'frequency' => 1,
            'terms' => '  ',
        ], 7, 3, 'SAR', 5);
        self::assertSame([], $errors);
        self::assertNotNull($terms);
        self::assertSame(['SAR', 5, 'none', 'none', 0, null], [
            $terms->rent->currency,
            $terms->graceDays,
            $terms->lateFeeType->value,
            $terms->increaseType,
            $terms->deposit->amount,
            $terms->text,
        ]);
        [$none, $errors] = ContractInput::read([
            'start_date' => '2026-02-30',
            'rent_amount' => 12.5,
            'frequency' => '1',
            'late_fee_type' => 'daily',
            'due_day' => 'first',
        ], 7, 3, 'EGP', 0);
        self::assertNull($none);
        self::assertSame([
            'start_date' => 'invalid',
            'end_date' => 'required',
            'rent_amount' => 'invalid',
            'due_day' => 'invalid',
            'late_fee_type' => 'not_allowed',
        ], $errors);
    }

    private function contract(ContractStatus $status): Contract
    {
        return new Contract(1, 'contract', $this->terms(), $status, null);
    }

    private function terms(int $rent = 500000, int $unit = 7): ContractTerms
    {
        return new ContractTerms(
            $unit,
            3,
            new LocalDate('2026-01-01'),
            new LocalDate('2026-12-31'),
            null,
            new Money($rent, 'EGP'),
            1,
            null,
            5,
            LateFeeType::None,
            0,
            'none',
            0,
            new Money(1000000, 'EGP'),
            false,
            null
        );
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
