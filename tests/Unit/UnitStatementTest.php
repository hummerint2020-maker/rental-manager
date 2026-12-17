<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Money\RoundingMode;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Reporting\Application\UnitStatement;
use RentalManager\Modules\Reporting\Application\UnitStatementSource;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\AccountRuleSet;

/** A unit's year by month (PLAN T10.3): money by month, and let days counted once and only up to today. */
final class UnitStatementTest extends TestCase
{
    public function testTheCurrentYearCountsLetDaysOnceAndOnlyUpToToday(): void
    {
        $view = $this->statement()->show('01UNITAAAAAAAAAAAAAAAAAAAA', 2026);
        self::assertSame(['id' => '01UNITAAAAAAAAAAAAAAAAAAAA', 'name' => 'شقة 1'], $view['unit']);
        self::assertCount(12, $view['rows']);
        self::assertSame([31, 28, 31, 30, 31, 15, 0, 0, 0, 0, 0, 0], array_column($view['rows'], 'days'));
        self::assertSame([22, 28, 31, 30, 31, 15, 0, 0, 0, 0, 0, 0], array_column($view['rows'], 'occupied_days'));
        self::assertSame(166, $view['total']['days']);
        self::assertSame(157, $view['total']['occupied_days']);
        self::assertSame(95, $view['total']['occupancy_percent']);

        self::assertSame(300000, $view['rows'][0]['net']['amount']);
        self::assertSame(150000, $view['rows'][1]['net']['amount']);
        self::assertSame(500000, $view['total']['expected']['amount']);
        self::assertSame(500000, $view['total']['collected']['amount']);
        self::assertSame(50000, $view['total']['expenses']['amount']);
        self::assertSame(['amount' => 450000, 'currency' => 'EGP'], $view['total']['net']);
    }

    public function testAPastYearCountsEveryDayAndALaterYearNone(): void
    {
        $past = $this->statement()->show('01UNITAAAAAAAAAAAAAAAAAAAA', 2025);
        self::assertSame(365, $past['total']['days']);
        self::assertSame(0, $past['total']['occupancy_percent']);
        $later = $this->statement()->show('01UNITAAAAAAAAAAAAAAAAAAAA', 2027);
        self::assertSame(0, $later['total']['days']);
        self::assertNull($later['total']['occupancy_percent']);
        self::assertSame(2026, $this->statement()->show('01UNITAAAAAAAAAAAAAAAAAAAA', null)['year']);
    }

    public function testAnUnknownUnitIsNotFound(): void
    {
        $this->expectException(NotFound::class);
        $this->statement()->show('01UNITZZZZZZZZZZZZZZZZZZZZ', 2026);
    }

    private function statement(): UnitStatement
    {
        $source = new class implements UnitStatementSource {
            public function unit(string $publicId): ?array
            {
                return $publicId === '01UNITAAAAAAAAAAAAAAAAAAAA'
                    ? ['id' => 7, 'public_id' => $publicId, 'name' => 'شقة 1']
                    : null;
            }

            public function expectedByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array
            {
                return str_starts_with($from->value, '2026') ? ['2026-01' => 500000] : [];
            }

            public function collectedByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array
            {
                return str_starts_with($from->value, '2026') ? ['2026-01' => 300000, '2026-02' => 200000] : [];
            }

            public function expensesByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array
            {
                return str_starts_with($from->value, '2026') ? ['2026-02' => 50000] : [];
            }

            public function lettings(int $unitId, LocalDate $from, LocalDate $to): array
            {
                // Overlapping, then touching: one let period from 10 January.
                return [
                    ['start' => '2026-03-20', 'end' => '2026-04-30'],
                    ['start' => '2026-01-10', 'end' => '2026-03-31'],
                    ['start' => '2026-05-01', 'end' => '2026-12-31'],
                ];
            }
        };
        $rules = new class implements AccountRules {
            public function current(): AccountRuleSet
            {
                return new AccountRuleSet('Africa/Cairo', 'EGP', RoundingMode::HalfUp, 100, 0);
            }
        };
        // 22:30 UTC on 14 June is already 15 June in Cairo.
        return new UnitStatement($source, $rules, new FrozenClock(new DateTimeImmutable('2026-06-14T22:30:00Z')));
    }
}
