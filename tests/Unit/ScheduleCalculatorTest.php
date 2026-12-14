<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Money\RoundingMode;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Schedule\IncreaseType;
use RentalManager\Modules\Billing\Domain\Schedule\ScheduleCalculator;
use RentalManager\Modules\Billing\Domain\Schedule\ScheduledCharge;
use RentalManager\Modules\Billing\Domain\Schedule\ScheduleTerms;

/** DOMAIN §7, case by case. Amounts are in piasters; the default rounding unit is 1 EGP (100). */
final class ScheduleCalculatorTest extends TestCase
{
    /**
     * @param array<int|string, mixed> $terms
     * @param array<int, string> $lines expected lines by position
     */
    #[DataProvider('schedules')]
    public function testSchedule(
        array $terms,
        int $count,
        array $lines,
        string $mode = 'half_up',
        int $unit = 100
    ): void {
        $calculator = new ScheduleCalculator(RoundingMode::from($mode), $unit);
        $schedule = array_map(self::describe(...), $calculator->schedule(self::terms($terms)));
        self::assertCount($count, $schedule, implode("\n", $schedule));
        foreach ($lines as $index => $line) {
            self::assertSame($line, $schedule[$index] ?? null, 'Line ' . $index);
        }
    }

    /** @return array<string, array{0: array<int|string, mixed>, 1: int, 2: array<int, string>, 3?: string, 4?: int}> */
    public static function schedules(): array
    {
        return [
            'a monthly year' => [['2026-01-01', '2026-12-31', 500000], 12, [
                0 => 'rent 2026-01-01..2026-01-31 due 2026-01-01 500000',
                11 => 'rent 2026-12-01..2026-12-31 due 2026-12-01 500000',
            ]],
            'a start on the 31st clamps each month' => [['2026-01-31', '2026-05-30', 500000], 4, [
                0 => 'rent 2026-01-31..2026-02-27 due 2026-01-31 500000',
                1 => 'rent 2026-02-28..2026-03-30 due 2026-02-28 500000',
                2 => 'rent 2026-03-31..2026-04-29 due 2026-03-31 500000',
                3 => 'rent 2026-04-30..2026-05-30 due 2026-04-30 500000',
            ]],
            'a start on the 31st in a leap year' => [['2028-01-31', '2028-03-30', 500000], 2, [
                0 => 'rent 2028-01-31..2028-02-28 due 2028-01-31 500000',
                1 => 'rent 2028-02-29..2028-03-30 due 2028-02-29 500000',
            ]],
            'a yearly contract from 29 February' => [['2024-02-29', '2027-02-27', 1200000, 'frequency' => 12], 3, [
                0 => 'rent 2024-02-29..2025-02-27 due 2024-02-29 1200000',
                1 => 'rent 2025-02-28..2026-02-27 due 2025-02-28 1200000',
                2 => 'rent 2026-02-28..2027-02-27 due 2026-02-28 1200000',
            ]],
            'a quarterly year' => [['2026-01-01', '2026-12-31', 1500000, 'frequency' => 3], 4, [
                3 => 'rent 2026-10-01..2026-12-31 due 2026-10-01 1500000',
            ]],
            'a short last quarter is prorated' => [['2026-01-01', '2026-11-15', 900000, 'frequency' => 3], 4, [
                2 => 'rent 2026-07-01..2026-09-30 due 2026-07-01 900000',
                3 => 'rent 2026-10-01..2026-11-15 due 2026-10-01 450000 prorated',
            ]],
            'a short last month rounds to 1 EGP' => [['2026-01-01', '2026-02-10', 500000], 2, [
                1 => 'rent 2026-02-01..2026-02-10 due 2026-02-01 178600 prorated',
            ]],
            'a short last month rounds to a piaster' => [['2026-01-01', '2026-02-10', 500000], 2, [
                1 => 'rent 2026-02-01..2026-02-10 due 2026-02-01 178571 prorated',
            ], 'half_up', 1],
            'half up rounds a half pound up' => [['2026-04-01', '2026-04-15', 3300], 1, [
                0 => 'rent 2026-04-01..2026-04-15 due 2026-04-01 1700 prorated',
            ]],
            'half even rounds a half pound to even' => [['2026-04-01', '2026-04-15', 3300], 1, [
                0 => 'rent 2026-04-01..2026-04-15 due 2026-04-01 1600 prorated',
            ], 'half_even'],
            'a rounding unit of 5 EGP' => [['2026-01-01', '2026-02-10', 500000], 2, [
                1 => 'rent 2026-02-01..2026-02-10 due 2026-02-01 178500 prorated',
            ], 'half_up', 500],
            'a due day inside the month' => [['2026-01-01', '2026-03-31', 500000, 'due_day' => 5], 3, [
                0 => 'rent 2026-01-01..2026-01-31 due 2026-01-05 500000',
                2 => 'rent 2026-03-01..2026-03-31 due 2026-03-05 500000',
            ]],
            'a due day of 31 is clamped' => [['2026-01-01', '2026-04-30', 500000, 'due_day' => 31], 4, [
                0 => 'rent 2026-01-01..2026-01-31 due 2026-01-31 500000',
                1 => 'rent 2026-02-01..2026-02-28 due 2026-02-28 500000',
                3 => 'rent 2026-04-01..2026-04-30 due 2026-04-30 500000',
            ]],
            'a due day of 30 in a leap February' => [['2028-02-01', '2028-02-29', 500000, 'due_day' => 30], 1, [
                0 => 'rent 2028-02-01..2028-02-29 due 2028-02-29 500000',
            ]],
            'a due day uses the start month even before the start' => [
                ['2026-01-15', '2026-02-14', 500000, 'due_day' => 1],
                1,
                [0 => 'rent 2026-01-15..2026-02-14 due 2026-01-01 500000'],
            ],
            'a percent increase from the anniversary' => [
                ['2026-01-01', '2027-12-31', 500000, 'increase' => ['percent', 1000]],
                24,
                [
                    11 => 'rent 2026-12-01..2026-12-31 due 2026-12-01 500000',
                    12 => 'rent 2027-01-01..2027-01-31 due 2027-01-01 550000',
                    23 => 'rent 2027-12-01..2027-12-31 due 2027-12-01 550000',
                ],
            ],
            'a percent increase compounds and rounds to 1 EGP' => [
                ['2026-01-01', '2028-12-31', 333333, 'frequency' => 12, 'increase' => ['percent', 750]],
                3,
                [
                    0 => 'rent 2026-01-01..2026-12-31 due 2026-01-01 333333',
                    1 => 'rent 2027-01-01..2027-12-31 due 2027-01-01 358300',
                    2 => 'rent 2028-01-01..2028-12-31 due 2028-01-01 385200',
                ],
            ],
            'a percent increase compounds and rounds to a piaster' => [
                ['2026-01-01', '2028-12-31', 333333, 'frequency' => 12, 'increase' => ['percent', 750]],
                3,
                [
                    1 => 'rent 2027-01-01..2027-12-31 due 2027-01-01 358333',
                    2 => 'rent 2028-01-01..2028-12-31 due 2028-01-01 385208',
                ],
                'half_up',
                1,
            ],
            'a fixed increase each year' => [
                ['2026-01-01', '2028-12-31', 1200000, 'frequency' => 12, 'increase' => ['fixed', 100000]],
                3,
                [
                    0 => 'rent 2026-01-01..2026-12-31 due 2026-01-01 1200000',
                    1 => 'rent 2027-01-01..2027-12-31 due 2027-01-01 1300000',
                    2 => 'rent 2028-01-01..2028-12-31 due 2028-01-01 1400000',
                ],
            ],
            'an increase on a quarterly contract' => [
                ['2026-03-01', '2027-08-31', 300000, 'frequency' => 3, 'increase' => ['percent', 500]],
                6,
                [
                    3 => 'rent 2026-12-01..2027-02-28 due 2026-12-01 300000',
                    4 => 'rent 2027-03-01..2027-05-31 due 2027-03-01 315000',
                    5 => 'rent 2027-06-01..2027-08-31 due 2027-06-01 315000',
                ],
            ],
            'an anniversary from the 31st' => [
                ['2026-01-31', '2027-02-27', 100000, 'increase' => ['fixed', 5000]],
                13,
                [
                    11 => 'rent 2026-12-31..2027-01-30 due 2026-12-31 100000',
                    12 => 'rent 2027-01-31..2027-02-27 due 2027-01-31 105000',
                ],
            ],
            'a prorated last month after an increase' => [
                ['2026-01-01', '2027-01-10', 310000, 'increase' => ['percent', 1000]],
                13,
                [12 => 'rent 2027-01-01..2027-01-10 due 2027-01-01 110000 prorated'],
            ],
            'the deposit comes first' => [['2026-01-01', '2026-03-31', 500000, 'deposit' => 1000000], 4, [
                0 => 'deposit 2026-01-01..2026-01-01 due 2026-01-01 1000000',
                1 => 'rent 2026-01-01..2026-01-31 due 2026-01-01 500000',
            ]],
            'a carried over deposit makes no charge' => [
                ['2026-01-01', '2026-03-31', 500000, 'deposit' => 1000000, 'carried_over' => true],
                3,
                [0 => 'rent 2026-01-01..2026-01-31 due 2026-01-01 500000'],
            ],
            'a zero deposit makes no charge' => [['2026-01-01', '2026-03-31', 500000, 'deposit' => 0], 3, [
                0 => 'rent 2026-01-01..2026-01-31 due 2026-01-01 500000',
            ]],
            'tracking starts later than the contract' => [
                ['2025-07-01', '2026-06-30', 500000, 'deposit' => 1000000, 'tracking' => '2026-01-01'],
                7,
                [
                    0 => 'deposit 2025-07-01..2025-07-01 due 2025-07-01 1000000',
                    1 => 'rent 2026-01-01..2026-01-31 due 2026-01-01 500000',
                    6 => 'rent 2026-06-01..2026-06-30 due 2026-06-01 500000',
                ],
            ],
            'tracking from mid-period skips that period' => [
                ['2026-01-01', '2026-06-30', 500000, 'tracking' => '2026-01-15'],
                5,
                [0 => 'rent 2026-02-01..2026-02-28 due 2026-02-01 500000'],
            ],
            'a one-day contract' => [['2026-05-10', '2026-05-10', 310000], 1, [
                0 => 'rent 2026-05-10..2026-05-10 due 2026-05-10 10000 prorated',
            ]],
            'a short yearly contract in a leap year' => [['2028-01-01', '2028-06-30', 3660000, 'frequency' => 12], 1, [
                0 => 'rent 2028-01-01..2028-06-30 due 2028-01-01 1820000 prorated',
            ]],
            'the longest allowed contract' => [['2026-01-01', '2075-12-31', 100000], 600, [
                599 => 'rent 2075-12-01..2075-12-31 due 2075-12-01 100000',
            ]],
        ];
    }

    /** @param array<int|string, mixed> $terms */
    #[DataProvider('invalidTerms')]
    public function testInvalidTermsAreReportedByField(array $terms, string $field, string $error): void
    {
        self::assertSame($error, self::terms($terms)->errors()[$field] ?? null);
    }

    /** @return array<string, array{0: array<int|string, mixed>, 1: string, 2: string}> */
    public static function invalidTerms(): array
    {
        return [
            'end before start' => [['2026-02-01', '2026-01-31', 100], 'end_date', 'before_start'],
            'over 600 periods' => [['2026-01-01', '2076-01-01', 100], 'end_date', 'too_long'],
            'tracking before start' => [
                ['2026-02-01', '2026-12-31', 100, 'tracking' => '2026-01-31'],
                'tracking_start_date',
                'outside_contract',
            ],
            'tracking after end' => [
                ['2026-02-01', '2026-12-31', 100, 'tracking' => '2027-01-01'],
                'tracking_start_date',
                'outside_contract',
            ],
            'no rent' => [['2026-01-01', '2026-12-31', 0], 'rent_amount', 'not_positive'],
            'every two months' => [['2026-01-01', '2026-12-31', 100, 'frequency' => 2], 'frequency', 'not_allowed'],
            'due day 32' => [['2026-01-01', '2026-12-31', 100, 'due_day' => 32], 'due_day', 'not_allowed'],
            'due day 0' => [['2026-01-01', '2026-12-31', 100, 'due_day' => 0], 'due_day', 'not_allowed'],
            'a zero percent' => [
                ['2026-01-01', '2026-12-31', 100, 'increase' => ['percent', 0]],
                'increase_value',
                'invalid',
            ],
            'over 100 percent' => [
                ['2026-01-01', '2026-12-31', 100, 'increase' => ['percent', 10001]],
                'increase_value',
                'invalid',
            ],
            'a value with no increase' => [
                ['2026-01-01', '2026-12-31', 100, 'increase' => ['none', 5]],
                'increase_value',
                'invalid',
            ],
            'a negative fixed increase' => [
                ['2026-01-01', '2026-12-31', 100, 'increase' => ['fixed', -5]],
                'increase_value',
                'invalid',
            ],
            'a negative deposit' => [['2026-01-01', '2026-12-31', 100, 'deposit' => -1], 'deposit_amount', 'invalid'],
        ];
    }

    public function testValidTermsHaveNoErrors(): void
    {
        self::assertSame([], self::terms(['2026-01-01', '2026-12-31', 100, 'tracking' => '2026-12-31'])->errors());
    }

    public function testTerminationProratesThePeriodItFallsIn(): void
    {
        $calculator = new ScheduleCalculator(RoundingMode::HalfUp, 100);
        $rent = new Money(310000, 'EGP');
        $start = new LocalDate('2026-03-01');
        $end = new LocalDate('2026-03-31');
        self::assertSame(310000, $calculator->prorate($rent, $start, $end, $end)->amount);
        self::assertSame(10000, $calculator->prorate($rent, $start, $end, $start)->amount);
        self::assertSame(150000, $calculator->prorate($rent, $start, $end, new LocalDate('2026-03-15'))->amount);
        $this->expectException(\InvalidArgumentException::class);
        $calculator->prorate($rent, $start, $end, new LocalDate('2026-04-01'));
    }

    public function testAnAmendmentChargesFromTheFirstPeriodOnOrAfterItsDate(): void
    {
        $calculator = new ScheduleCalculator(RoundingMode::HalfUp, 100);
        $describe = static fn (array $lines): array => array_map(self::describe(...), $lines);
        $amend = static fn (array $terms, string $effective, int $rent): array => $describe($calculator->amended(
            self::terms($terms),
            new LocalDate($effective),
            new Money($rent, 'EGP')
        ));
        $lines = $amend(['2026-01-01', '2026-12-31', 100000], '2026-04-01', 120000);
        self::assertCount(9, $lines);
        self::assertSame('rent 2026-04-01..2026-04-30 due 2026-04-01 120000', $lines[0]);
        self::assertSame('rent 2026-12-01..2026-12-31 due 2026-12-01 120000', $lines[8]);
        $raised = $amend(['2026-01-01', '2027-12-31', 100000, 'increase' => ['percent', 1000]], '2026-07-15', 200000);
        self::assertCount(17, $raised);
        self::assertSame('rent 2026-08-01..2026-08-31 due 2026-08-01 200000', $raised[0]);
        self::assertSame('rent 2026-12-01..2026-12-31 due 2026-12-01 200000', $raised[4]);
        self::assertSame('rent 2027-01-01..2027-01-31 due 2027-01-01 220000', $raised[5]);
        self::assertSame(
            ['rent 2027-03-01..2027-03-31 due 2027-03-01 300000'],
            array_slice($amend(
                ['2026-01-01', '2027-12-31', 100000, 'increase' => ['fixed', 5000]],
                '2027-03-01',
                300000
            ), 0, 1)
        );
        self::assertSame(
            ['rent 2026-12-01..2026-12-15 due 2026-12-01 150000 prorated'],
            $amend(['2026-01-01', '2026-12-15', 100000], '2026-11-20', 310000)
        );
        $tracked = $amend(['2026-01-01', '2026-12-31', 100000, 'tracking' => '2026-06-01'], '2026-03-01', 90000);
        self::assertSame('rent 2026-06-01..2026-06-30 due 2026-06-01 90000', $tracked[0]);
        self::assertSame([], $amend(['2026-01-01', '2026-12-31', 100000], '2026-12-02', 90000));
        $this->expectException(\InvalidArgumentException::class);
        $calculator->amended(
            self::terms(['2026-01-01', '2026-12-31', 100000]),
            new LocalDate('2026-02-01'),
            new Money(0, 'EGP')
        );
    }

    /** @param array<string|int, mixed> $terms */
    private static function terms(array $terms): ScheduleTerms
    {
        /** @var array{0: string, 1: string} $increase */
        $increase = $terms['increase'] ?? ['none', 0];
        return new ScheduleTerms(
            new LocalDate((string) $terms[0]),
            new LocalDate((string) $terms[1]),
            new Money((int) $terms[2], 'EGP'),
            (int) ($terms['frequency'] ?? 1),
            isset($terms['due_day']) ? (int) $terms['due_day'] : null,
            IncreaseType::from($increase[0]),
            (int) $increase[1],
            isset($terms['deposit']) ? new Money((int) $terms['deposit'], 'EGP') : null,
            (bool) ($terms['carried_over'] ?? false),
            isset($terms['tracking']) ? new LocalDate((string) $terms['tracking']) : null
        );
    }

    private static function describe(ScheduledCharge $line): string
    {
        return sprintf(
            '%s %s..%s due %s %d%s',
            $line->type->value,
            $line->periodStart->value,
            $line->periodEnd->value,
            $line->dueDate->value,
            $line->amount->amount,
            $line->prorated ? ' prorated' : ''
        );
    }
}
