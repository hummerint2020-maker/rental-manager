<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Money\RoundingMode;

final class MoneyTest extends TestCase
{
    public function testArithmeticAndCurrency(): void
    {
        $debit = new Money(-4, 'EGP');
        $credit = new Money(9, 'EGP');
        self::assertEquals(new Money(5, 'EGP'), $debit->add($credit));
        self::assertEquals(new Money(-13, 'EGP'), $debit->sub($credit));
        self::assertSame(-1, $debit->compare($credit));
        $this->expectException(InvalidArgumentException::class);
        $credit->add(new Money(1, 'USD'));
    }

    public function testFloatIsRejectedEvenWhenIntegral(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Money(10.0, 'EGP');
    }

    /** @return list<array{int, int, int, int, int, int}> */
    public static function ratios(): array
    {
        return [
            [5, 1, 2, 1, 3, 2], [-5, 1, 2, 1, -3, -2], [5, -1, 2, 1, -3, -2],
            [-7, -1, 2, 1, 4, 4], [249, 1, 1, 100, 200, 200], [250, 1, 1, 100, 300, 200],
            [251, 1, 1, 100, 300, 300], [499, 1, 2, 100, 200, 200], [501, 1, 2, 100, 300, 300],
            [3, 1, 2, 3, 3, 0], [9, 1, 2, 3, 6, 6], [0, PHP_INT_MIN, 1, 1, 0, 0],
            [PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX, 1, PHP_INT_MAX, PHP_INT_MAX],
            [PHP_INT_MIN, 1, 1, 1, PHP_INT_MIN, PHP_INT_MIN],
            [PHP_INT_MAX - 1, 3, 2, PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX],
        ];
    }

    #[DataProvider('ratios')]
    public function testRoundsOnceToAccountUnit(int $a, int $n, int $d, int $unit, int $up, int $even): void
    {
        $money = new Money($a, 'EGP');
        self::assertSame($up, $money->multiplyRatio($n, $d, RoundingMode::HalfUp, $unit)->amount);
        self::assertSame($even, $money->multiplyRatio($n, $d, RoundingMode::HalfEven, $unit)->amount);
    }

    public function testOverflowIsReported(): void
    {
        $this->expectException(OverflowException::class);
        (new Money(PHP_INT_MIN, 'EGP'))->multiplyRatio(-1, 1, RoundingMode::HalfUp);
    }

    public function testWeightedAllocationConservesMoneyAndHasStableTies(): void
    {
        $parts = (new Money(-7, 'EGP'))->allocate([0, 1, 1, 2]);
        self::assertSame([0, -2, -2, -3], array_map(static fn (Money $m): int => $m->amount, $parts));
        self::assertEquals([new Money(1, 'EGP'), new Money(0, 'EGP')], (new Money(1, 'EGP'))->allocate([1, 1]));
        self::assertSame(PHP_INT_MIN, (new Money(PHP_INT_MIN, 'EGP'))->allocate([PHP_INT_MAX])[0]->amount);
    }

    public function testRejectsZeroWeightTotal(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Money(5, 'EGP'))->allocate([0, 0]);
    }
}
