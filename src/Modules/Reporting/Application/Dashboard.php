<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * GET /dashboard (PLAN T10.1): the owner's landing page in one call. Key figures, what needs attention, the
 * overdue charges owing most, contracts ending within 60 days, open maintenance, and six months of collected
 * against expected. "Collected" is money applied to charges, dated by when it was received, so a deposit is never
 * income and a payment that was reversed no longer counts.
 */
final class Dashboard
{
    public const EXPIRING_DAYS = 60;
    private const LIST_SIZE = 5;
    private const MONTHS = 6;

    public function __construct(
        private readonly DashboardSource $source,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /** @return array<string, mixed> */
    public function show(): array
    {
        $rules = $this->rules->current();
        $currency = $rules->currency;
        $today = $this->clock->today(new DateTimeZone($rules->timezone));
        $soon = $today->addDays(self::EXPIRING_DAYS);
        $first = $today->withDayClamped(1)->addMonthsClamped(1 - self::MONTHS);
        $last = $today->withDayClamped(1)->addMonthsClamped(1)->addDays(-1);
        $money = static fn (int $amount): array => ['amount' => $amount, 'currency' => $currency];

        $counts = $this->source->counts($today, $soon, $currency);
        $expected = $this->source->expectedByMonth($first, $last, $currency);
        $collected = $this->source->collectedByMonth($first, $last, $currency);
        $months = [];
        for ($month = $first; $month->compare($last) <= 0; $month = $month->addMonthsClamped(1)) {
            $key = substr($month->value, 0, 7);
            $months[] = [
                'month' => $key,
                'expected' => $money($expected[$key] ?? 0),
                'collected' => $money($collected[$key] ?? 0),
            ];
        }
        $current = $months[count($months) - 1];

        $attention = [];
        foreach (
            [
                'approvals' => $counts['pending_submissions'],
                'overdue' => $counts['overdue_count'],
                'expired' => $counts['expired_open'],
                'expiring' => $counts['expiring'],
                'maintenance' => $counts['open_maintenance'],
            ] as $kind => $count
        ) {
            if ($count > 0) {
                $attention[] = ['kind' => $kind, 'count' => $count]
                    + ($kind === 'overdue' ? ['amount' => $money($counts['overdue_amount'])] : []);
            }
        }

        return [
            'today' => $today->value,
            'currency' => $currency,
            'kpis' => [
                'units_total' => $counts['units_total'],
                'units_rented' => $counts['units_rented'],
                'units_vacant' => max(0, $counts['units_total'] - $counts['units_rented']),
                'collected_this_month' => $current['collected'],
                'expected_this_month' => $current['expected'],
                'overdue' => $money($counts['overdue_amount']),
                'held_deposits' => $money($counts['held_deposits']),
                'pending_approvals' => $counts['pending_submissions'],
            ],
            'attention' => $attention,
            'overdue' => array_map(static function (array $row) use ($today, $money): array {
                $late = (new LocalDate($row['due_date']))->addDays($row['grace_days']);
                return [
                    'charge' => [
                        'id' => $row['id'],
                        'type' => $row['type'],
                        'description' => $row['description'],
                        'due_date' => $row['due_date'],
                    ],
                    'remaining' => $money($row['remaining']),
                    'days_overdue' => $late->daysUntil($today),
                    'renter' => ['id' => $row['renter_id'], 'name' => $row['renter_name']],
                    'unit' => $row['unit_id'] === null ? null : ['id' => $row['unit_id'], 'name' => $row['unit_name']],
                ];
            }, $this->source->overdue($today, $currency, self::LIST_SIZE)),
            'expiring' => array_map(static fn (array $row): array => [
                'contract' => ['id' => $row['id'], 'end_date' => $row['end_date']],
                'days_left' => $today->daysUntil(new LocalDate($row['end_date'])),
                'renter' => ['id' => $row['renter_id'], 'name' => $row['renter_name']],
                'unit' => ['id' => $row['unit_id'], 'name' => $row['unit_name']],
            ], $this->source->expiring($today, $soon, self::LIST_SIZE)),
            'maintenance' => array_map(static fn (array $row): array => [
                'id' => $row['id'],
                'title' => $row['title'],
                'status' => $row['status'],
                'created_at' => $row['created_at'],
                'unit' => ['id' => $row['unit_id'], 'name' => $row['unit_name']],
            ], $this->source->maintenance(self::LIST_SIZE)),
            'months' => $months,
        ];
    }
}
