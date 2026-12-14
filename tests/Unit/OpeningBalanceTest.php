<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Application\OpeningInput;
use RentalManager\Modules\Leasing\Domain\ContractTerms;
use RentalManager\Modules\Leasing\Domain\LateFeeType;
use RentalManager\Modules\Leasing\Domain\OpeningBalance;
use RentalManager\Modules\Leasing\Domain\OpeningLine;

final class OpeningBalanceTest extends TestCase
{
    public function testInputIsReadAndZeroMeansNone(): void
    {
        [$opening, $errors] = OpeningInput::read([
            'arrears' => [['description' => ' Old rent ', 'due_date' => '2026-01-05', 'amount' => '120000']],
            'deposit_held' => '0',
            'credit' => '',
        ], 'EGP');
        self::assertSame([], $errors);
        self::assertInstanceOf(OpeningBalance::class, $opening);
        self::assertSame([
            'arrears' => [['description' => 'Old rent', 'due_date' => '2026-01-05', 'amount' => 120000]],
            'deposit_held' => null,
            'credit' => null,
        ], $opening->toArray());
        self::assertTrue(OpeningInput::read([], 'EGP')[0]?->isEmpty());
    }

    public function testWrongTypesAreFieldErrors(): void
    {
        [$opening, $errors] = OpeningInput::read([
            'arrears' => ['x' => []],
            'deposit_held' => 1.5,
            'credit' => 'ten',
        ], 'EGP');
        self::assertNull($opening);
        self::assertSame([
            'opening_balance.arrears' => 'invalid',
            'opening_balance.deposit_held' => 'invalid',
            'opening_balance.credit' => 'invalid',
        ], $errors);
        [, $errors] = OpeningInput::read(['arrears' => ['line', ['description' => 3]]], 'EGP');
        self::assertSame([
            'opening_balance.arrears.0.description' => 'invalid',
            'opening_balance.arrears.1.description' => 'invalid',
            'opening_balance.arrears.1.due_date' => 'required',
            'opening_balance.arrears.1.amount' => 'required',
        ], $errors);
    }

    public function testTheHeldDepositMustFitTheContractDeposit(): void
    {
        $held = static fn (int $amount): OpeningBalance => new OpeningBalance([], new Money($amount, 'EGP'), null);
        self::assertSame([], $held(100000)->errors($this->terms(100000, false)));
        self::assertSame(
            ['opening_balance.deposit_held' => 'exceeds_deposit'],
            $held(100001)->errors($this->terms(100000, false))
        );
        self::assertSame(['opening_balance.deposit_held' => 'no_deposit'], $held(1)->errors($this->terms(0, false)));
        self::assertSame(
            ['opening_balance.deposit_held' => 'no_deposit'],
            $held(1)->errors($this->terms(100000, true))
        );
        self::assertSame(
            ['opening_balance.deposit_held' => 'not_positive', 'opening_balance.credit' => 'not_positive'],
            (new OpeningBalance([], new Money(-1, 'EGP'), new Money(-1, 'EGP')))->errors($this->terms(100, false))
        );
    }

    public function testArrearsLinesAreChecked(): void
    {
        $line = static fn (string $description, int $amount): OpeningLine => new OpeningLine(
            $description,
            new LocalDate('2026-01-01'),
            new Money($amount, 'EGP')
        );
        $opening = new OpeningBalance([$line('', 1), $line(str_repeat('a', 191), 0), $line('ok', 1)], null, null);
        self::assertSame([
            'opening_balance.arrears.0.description' => 'required',
            'opening_balance.arrears.1.description' => 'too_long',
            'opening_balance.arrears.1.amount' => 'not_positive',
        ], $opening->errors($this->terms(0, false)));
        $many = new OpeningBalance(array_fill(0, OpeningBalance::MAX_ARREARS + 1, $line('ok', 1)), null, null);
        self::assertSame(['opening_balance.arrears' => 'too_many'], $many->errors($this->terms(0, false)));
    }

    public function testStoredFormRoundTrips(): void
    {
        $opening = new OpeningBalance(
            [new OpeningLine('إيجار قديم', new LocalDate('2025-12-01'), new Money(5000, 'EGP'))],
            new Money(700, 'EGP'),
            new Money(30, 'EGP')
        );
        $back = OpeningBalance::fromArray($opening->toArray(), 'EGP');
        self::assertSame($opening->toArray(), $back->toArray());
        self::assertSame('EGP', $back->credit?->currency);
    }

    private function terms(int $deposit, bool $carriedOver): ContractTerms
    {
        return new ContractTerms(
            1,
            1,
            new LocalDate('2026-01-01'),
            new LocalDate('2026-12-31'),
            null,
            new Money(100000, 'EGP'),
            1,
            null,
            0,
            LateFeeType::None,
            0,
            'none',
            0,
            new Money($deposit, 'EGP'),
            $carriedOver,
            null
        );
    }
}
