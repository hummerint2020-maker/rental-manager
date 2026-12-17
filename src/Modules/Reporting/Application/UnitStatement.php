<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * One unit's year by month (PLAN T10.3): what was due and collected on its charges, what was spent on it, the net
 * (collected less expenses) and how many days it was let. Days are counted up to today, so the occupancy of the
 * current year is of the days gone by; a later year has none yet.
 */
final class UnitStatement
{
    public function __construct(
        private readonly UnitStatementSource $source,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /** @return array<string, mixed> */
    public function show(string $unitPublicId, ?int $year): array
    {
        $unit = $this->source->unit($unitPublicId) ?? throw new NotFound('not_found', 'Unit not found.');
        $rules = $this->rules->current();
        $today = $this->clock->today(new DateTimeZone($rules->timezone));
        $currency = $rules->currency;
        $year ??= (int) substr($today->value, 0, 4);
        $first = new LocalDate(sprintf('%04d-01-01', $year));
        $last = new LocalDate(sprintf('%04d-12-31', $year));
        $expected = $this->source->expectedByMonth($unit['id'], $first, $last, $currency);
        $collected = $this->source->collectedByMonth($unit['id'], $first, $last, $currency);
        $expenses = $this->source->expensesByMonth($unit['id'], $first, $last, $currency);
        $lettings = self::merged($this->source->lettings($unit['id'], $first, $last));
        $money = static fn (int $amount): array => ['amount' => $amount, 'currency' => $currency];

        $rows = [];
        $totals = ['expected' => 0, 'collected' => 0, 'expenses' => 0, 'days' => 0, 'occupied' => 0];
        for ($month = $first; $month->compare($last) <= 0; $month = $month->addMonthsClamped(1)) {
            $key = substr($month->value, 0, 7);
            $end = $month->withDayClamped($month->daysInMonth());
            $counted = $end->compare($today) > 0 ? $today : $end;
            $days = $month->compare($today) > 0 ? 0 : $month->daysUntil($counted) + 1;
            $occupied = $days === 0 ? 0 : self::overlap($lettings, $month, $counted);
            $row = [
                'expected' => $expected[$key] ?? 0,
                'collected' => $collected[$key] ?? 0,
                'expenses' => $expenses[$key] ?? 0,
            ];
            foreach ($row as $name => $amount) {
                $totals[$name] += $amount;
            }
            $totals['days'] += $days;
            $totals['occupied'] += $occupied;
            $rows[] = [
                'month' => $key,
                'expected' => $money($row['expected']),
                'collected' => $money($row['collected']),
                'expenses' => $money($row['expenses']),
                'net' => $money($row['collected'] - $row['expenses']),
                'days' => $days,
                'occupied_days' => $occupied,
            ];
        }
        return [
            'unit' => ['id' => $unit['public_id'], 'name' => $unit['name']],
            'year' => $year,
            'as_of' => $today->value,
            'currency' => $currency,
            'rows' => $rows,
            'total' => [
                'expected' => $money($totals['expected']),
                'collected' => $money($totals['collected']),
                'expenses' => $money($totals['expenses']),
                'net' => $money($totals['collected'] - $totals['expenses']),
                'days' => $totals['days'],
                'occupied_days' => $totals['occupied'],
                'occupancy_percent' => $totals['days'] === 0
                    ? null
                    : (int) round(100 * $totals['occupied'] / $totals['days']),
            ],
        ];
    }

    /**
     * Lettings joined where they overlap or touch (a renewal starting the day after), so no day counts twice.
     *
     * @param list<array{start: string, end: string}> $lettings
     * @return list<array{LocalDate, LocalDate}>
     */
    private static function merged(array $lettings): array
    {
        usort($lettings, static fn (array $a, array $b): int => strcmp($a['start'], $b['start']));
        $merged = [];
        foreach ($lettings as $letting) {
            $start = new LocalDate($letting['start']);
            $end = new LocalDate($letting['end']);
            if ($end->compare($start) < 0) {
                continue;
            }
            $lastIndex = count($merged) - 1;
            if ($lastIndex >= 0 && $start->compare($merged[$lastIndex][1]->addDays(1)) <= 0) {
                if ($end->compare($merged[$lastIndex][1]) > 0) {
                    $merged[$lastIndex][1] = $end;
                }
                continue;
            }
            $merged[] = [$start, $end];
        }
        return $merged;
    }

    /** @param list<array{LocalDate, LocalDate}> $lettings days of `$from`..`$to` (both included) that are let */
    private static function overlap(array $lettings, LocalDate $from, LocalDate $to): int
    {
        $days = 0;
        foreach ($lettings as [$start, $end]) {
            $a = $start->compare($from) > 0 ? $start : $from;
            $b = $end->compare($to) < 0 ? $end : $to;
            if ($a->compare($b) <= 0) {
                $days += $a->daysUntil($b) + 1;
            }
        }
        return $days;
    }
}
