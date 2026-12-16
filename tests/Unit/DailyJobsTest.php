<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Jobs\DailyJobRegistry;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Money\RoundingMode;
use RentalManager\Kernel\Outbox\OutboxCleanup;
use RentalManager\Modules\Billing\Domain\LateFeeRule;

/** Late fee amounts (DOMAIN §13) and the daily job registry (PLAN T8.3). */
final class DailyJobsTest extends TestCase
{
    public function testLateFeesAreFixedOrAPercentOfTheChargeRoundedByTheAccountRule(): void
    {
        $rent = new Money(333333, 'EGP');
        self::assertNull((new LateFeeRule('none', 0))->fee($rent, RoundingMode::HalfUp, 1));
        self::assertSame(15000, (new LateFeeRule('fixed', 15000))->fee($rent, RoundingMode::HalfUp, 1)?->amount);
        self::assertSame(16667, (new LateFeeRule('percent', 500))->fee($rent, RoundingMode::HalfUp, 1)?->amount);
        self::assertSame(16700, (new LateFeeRule('percent', 500))->fee($rent, RoundingMode::HalfUp, 100)?->amount);
        self::assertNull((new LateFeeRule('percent', 1))->fee(new Money(10, 'EGP'), RoundingMode::HalfUp, 1));
        $this->expectException(InvalidArgumentException::class);
        new LateFeeRule('daily', 10);
    }

    public function testModulesDeclareJobsByUniqueKeyAfterTheOutboxCleanup(): void
    {
        $registry = new DailyJobRegistry([
            'A' => new ModuleDefinition('A', jobs: [['key' => 'a.one', 'service' => 'One']]),
            'B' => new ModuleDefinition('B', jobs: [['key' => 'b.two', 'service' => 'Two']]),
        ]);
        self::assertSame(
            ['kernel.outbox_cleanup' => OutboxCleanup::class, 'a.one' => 'One', 'b.two' => 'Two'],
            $registry->all()
        );
        $invalid = [[['key' => 'a.one', 'service' => 'Other']], [['key' => 'Bad Key', 'service' => 'X']], ['x']];
        foreach ($invalid as $jobs) {
            try {
                new DailyJobRegistry([
                    'A' => new ModuleDefinition('A', jobs: [['key' => 'a.one', 'service' => 'One']]),
                    'C' => new ModuleDefinition('C', jobs: $jobs),
                ]);
                self::fail('An invalid or repeated job is refused.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
