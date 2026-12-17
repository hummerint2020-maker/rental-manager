<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * The MVP reports (PLAN T10.2): overdue charges by age, monthly income, the receipt register and held deposits. The
 * renter statement is the T5.8 statement. Amounts are in the account currency; dates follow the account's time
 * zone. A renter or unit filter from another account answers 404, as the record itself would.
 */
final class Reports
{
    /** Overdue age buckets in days past the due date and grace days, upper bounds inclusive. */
    public const BUCKETS = ['1_30' => 30, '31_60' => 60, '61_90' => 90, '91_plus' => PHP_INT_MAX];
    public const INCOME_MONTHS_MAX = 24;
    public const RECEIPT_DAYS_MAX = 366;
    private const DEPTH_MAX = 100;

    public function __construct(
        private readonly ReportSource $source,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /** @return array<string, mixed> */
    public function overdue(?string $renter, ?string $unit): array
    {
        $renterId = $renter === null ? null : $this->renter($renter);
        $unitId = $unit === null ? null : $this->unit($unit);
        [$today, $currency] = $this->basics();
        $money = self::money($currency);
        $buckets = array_fill_keys(array_keys(self::BUCKETS), 0);
        $rows = [];
        foreach ($this->source->overdue($today, $currency, $renterId, $unitId) as $row) {
            $days = (new LocalDate($row['due_date']))->addDays($row['grace_days'])->daysUntil($today);
            $bucket = self::bucket($days);
            $buckets[$bucket] += $row['remaining'];
            $rows[] = [
                'charge' => [
                    'id' => $row['id'],
                    'type' => $row['type'],
                    'description' => $row['description'],
                    'due_date' => $row['due_date'],
                    'amount' => $money($row['amount']),
                ],
                'renter' => ['id' => $row['renter_id'], 'name' => $row['renter_name']],
                'unit' => $row['unit_id'] === null ? null : ['id' => $row['unit_id'], 'name' => $row['unit_name']],
                'days_overdue' => $days,
                'bucket' => $bucket,
                'remaining' => $money($row['remaining']),
            ];
        }
        return [
            'as_of' => $today->value,
            'currency' => $currency,
            'filters' => ['renter_id' => $renter, 'unit_id' => $unit],
            'rows' => $rows,
            'buckets' => array_map($money, $buckets),
            'total' => $money(array_sum($buckets)),
        ];
    }

    /**
     * Months run from `$from` to `$to` (YYYY-MM, both included); by default the current year so far.
     *
     * @return array<string, mixed>
     */
    public function income(?string $from, ?string $to): array
    {
        [$today, $currency] = $this->basics();
        $first = $from === null ? new LocalDate(substr($today->value, 0, 4) . '-01-01') : new LocalDate($from . '-01');
        $lastMonth = $to === null ? $today->withDayClamped(1) : new LocalDate($to . '-01');
        if ($first->compare($lastMonth) > 0) {
            throw ValidationFailed::fields(['to' => 'too_small']);
        }
        if ($first->addMonthsClamped(self::INCOME_MONTHS_MAX)->compare($lastMonth) <= 0) {
            throw ValidationFailed::fields(['to' => 'too_large']);
        }
        $last = $lastMonth->addMonthsClamped(1)->addDays(-1);
        $expected = $this->source->expectedByMonth($first, $last, $currency);
        $collected = $this->source->collectedByMonth($first, $last, $currency);
        $money = self::money($currency);
        $rows = [];
        $totals = ['expected' => 0, 'collected' => 0];
        for ($month = $first; $month->compare($last) <= 0; $month = $month->addMonthsClamped(1)) {
            $key = substr($month->value, 0, 7);
            $due = $expected[$key] ?? 0;
            $paid = $collected[$key] ?? 0;
            $totals['expected'] += $due;
            $totals['collected'] += $paid;
            $rows[] = [
                'month' => $key,
                'expected' => $money($due),
                'collected' => $money($paid),
                'difference' => $money($paid - $due),
            ];
        }
        return [
            'currency' => $currency,
            'filters' => ['from' => substr($first->value, 0, 7), 'to' => substr($last->value, 0, 7)],
            'rows' => $rows,
            'total' => [
                'expected' => $money($totals['expected']),
                'collected' => $money($totals['collected']),
                'difference' => $money($totals['collected'] - $totals['expected']),
            ],
        ];
    }

    /**
     * Receipts received from `$from` to `$to` (by default this month so far), optionally of one status and renter.
     *
     * @return array<string, mixed>
     */
    public function receipts(?LocalDate $from, ?LocalDate $to, ?string $status, ?string $renter): array
    {
        $renterId = $renter === null ? null : $this->renter($renter);
        [$today, $currency] = $this->basics();
        $to ??= $today;
        $from ??= $to->withDayClamped(1);
        if ($from->compare($to) > 0) {
            throw ValidationFailed::fields(['to' => 'too_small']);
        }
        if ($from->daysUntil($to) >= self::RECEIPT_DAYS_MAX) {
            throw ValidationFailed::fields(['to' => 'too_large']);
        }
        $money = self::money($currency);
        $rows = [];
        $issued = ['count' => 0, 'amount' => 0];
        $voided = ['count' => 0, 'amount' => 0];
        foreach ($this->source->receipts($from, $to, $currency, $status, $renterId) as $row) {
            if ($row['status'] === 'voided') {
                ++$voided['count'];
                $voided['amount'] += $row['amount'];
            } else {
                ++$issued['count'];
                $issued['amount'] += $row['amount'];
            }
            $rows[] = [
                'id' => $row['id'],
                'number' => $row['number'],
                'status' => $row['status'],
                'received_on' => $row['received_on'],
                'amount' => $money($row['amount']),
                'voided_at' => $row['voided_at'],
                'void_reason' => $row['void_reason'],
                'renter' => ['id' => $row['renter_id'], 'name' => $row['renter_name']],
            ];
        }
        return [
            'currency' => $currency,
            'filters' => ['from' => $from->value, 'to' => $to->value, 'status' => $status, 'renter_id' => $renter],
            'rows' => $rows,
            'issued' => ['count' => $issued['count'], 'amount' => $money($issued['amount'])],
            'voided' => ['count' => $voided['count'], 'amount' => $money($voided['amount'])],
        ];
    }

    /**
     * Deposits held now, per holding contract, largest first. A deposit moved to a renewal is held by the renewal
     * (DOMAIN §6, §12); contracts holding nothing are left out unless a draft settlement is open on them.
     *
     * @return array<string, mixed>
     */
    public function deposits(): array
    {
        [$today, $currency] = $this->basics();
        $moves = $this->source->depositTransfers();
        $held = [];
        foreach ($this->source->depositBalances($currency) as $contractId => $amount) {
            $holder = $contractId;
            $steps = 0;
            while (isset($moves[$holder]) && $steps++ < self::DEPTH_MAX) {
                $holder = $moves[$holder];
            }
            $held[$holder] = ($held[$holder] ?? 0) + $amount;
        }
        $contracts = $this->source->contracts(array_keys($held));
        $money = self::money($currency);
        $rows = [];
        foreach ($held as $contractId => $amount) {
            $contract = $contracts[$contractId] ?? null;
            if ($contract === null || ($amount === 0 && $contract['settlement_status'] !== 'draft')) {
                continue;
            }
            $rows[] = [
                'contract' => [
                    'id' => $contract['id'],
                    'status' => $contract['status'],
                    'start_date' => $contract['start_date'],
                    'end_date' => $contract['termination_date'] ?? $contract['end_date'],
                ],
                'renter' => ['id' => $contract['renter_id'], 'name' => $contract['renter_name']],
                'unit' => ['id' => $contract['unit_id'], 'name' => $contract['unit_name']],
                'held' => $money($amount),
                'settlement' => $contract['settlement_id'] === null ? null : [
                    'id' => $contract['settlement_id'],
                    'status' => $contract['settlement_status'],
                ],
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $b['held']['amount'] <=> $a['held']['amount']);
        return [
            'as_of' => $today->value,
            'currency' => $currency,
            'rows' => $rows,
            'total' => $money(array_sum(array_map(static fn (array $row): int => $row['held']['amount'], $rows))),
        ];
    }

    public static function bucket(int $daysOverdue): string
    {
        foreach (self::BUCKETS as $bucket => $upTo) {
            if ($daysOverdue <= $upTo) {
                return $bucket;
            }
        }
        return '91_plus';
    }

    /** @return array{LocalDate, string} today in the account's time zone and the account currency */
    private function basics(): array
    {
        $rules = $this->rules->current();
        return [$this->clock->today(new DateTimeZone($rules->timezone)), $rules->currency];
    }

    private function renter(string $publicId): int
    {
        return $this->source->renterId($publicId) ?? throw new NotFound('not_found', 'Renter not found.');
    }

    private function unit(string $publicId): int
    {
        return $this->source->unitId($publicId) ?? throw new NotFound('not_found', 'Unit not found.');
    }

    /** @return callable(int): array{amount: int, currency: string} */
    private static function money(string $currency): callable
    {
        return static fn (int $amount): array => ['amount' => $amount, 'currency' => $currency];
    }
}
