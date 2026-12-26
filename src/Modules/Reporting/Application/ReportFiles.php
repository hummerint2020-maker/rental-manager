<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use InvalidArgumentException;
use RentalManager\Kernel\Paper\AccountLogos;
use RentalManager\Kernel\Time\DateText;
use RentalManager\Modules\Settings\Api\DocumentIssuer;

/**
 * The MVP reports as CSV and PDF files (PLAN T10.2), in the account's document language. Each file holds every row
 * the report's filters select, not one page of it; PDFs are rendered fresh, as the ledger moves on.
 */
final class ReportFiles
{
    public const REPORTS = ['overdue', 'income', 'receipts', 'deposits'];

    /** @var array<string, array<string, string>> */
    private const LABELS = [
        'ar' => [
            'overdue' => 'تقرير المتأخرات', 'income' => 'تقرير الدخل الشهري', 'receipts' => 'سجل الإيصالات',
            'deposits' => 'التأمينات المحتجزة', 'as_of' => 'حتى تاريخ', 'period' => 'الفترة', 'renter' => 'المستأجر',
            'unit' => 'الوحدة', 'charge' => 'المستحق', 'due_date' => 'تاريخ الاستحقاق', 'days' => 'أيام التأخير',
            'age' => 'الفئة', 'remaining' => 'المتبقي', 'total' => 'الإجمالي', 'month' => 'الشهر',
            'expected' => 'المستحق', 'collected' => 'المحصّل', 'difference' => 'الفرق', 'number' => 'رقم الإيصال',
            'received_on' => 'تاريخ الاستلام', 'amount' => 'المبلغ', 'status' => 'الحالة', 'issued' => 'صادر',
            'voided' => 'ملغى', 'void_reason' => 'سبب الإلغاء', 'contract' => 'العقد', 'held' => 'المحتجز',
            'settlement' => 'التسوية', 'draft' => 'مسودة', 'finalized' => 'نهائية', 'none' => '—',
            'active' => 'ساري', 'ended' => 'منتهٍ', 'terminated' => 'منهى', 'no_rows' => 'لا توجد بيانات.',
            'deposits_note' => 'التأمين التزام على المالك وليس دخلًا.',
            'income_note' => 'المحصّل هو ما سُدِّد من المستحقات بتاريخ استلام الدفعة، بدون التأمينات.',
            'rent' => 'إيجار', 'deposit' => 'تأمين', 'opening_balance' => 'رصيد قديم', 'late_fee' => 'غرامة تأخير',
            'utility' => 'مرافق', 'maintenance' => 'صيانة', 'other' => 'أخرى',
            'unit_statement' => 'كشف حساب الوحدة', 'year' => 'السنة', 'expenses' => 'المصروفات',
            'net' => 'الصافي', 'occupied' => 'أيام الإشغال', 'occupancy' => 'نسبة الإشغال',
            'unit_note' => 'الصافي هو المحصّل ناقص المصروفات. أيام الإشغال محسوبة حتى اليوم.',
            '1_30' => 'من 1 إلى 30 يومًا', '31_60' => 'من 31 إلى 60 يومًا', '61_90' => 'من 61 إلى 90 يومًا',
            '91_plus' => 'أكثر من 90 يومًا',
        ],
        'en' => [
            'overdue' => 'Overdue report', 'income' => 'Monthly income', 'receipts' => 'Receipt register',
            'deposits' => 'Deposits held', 'as_of' => 'As of', 'period' => 'Period', 'renter' => 'Renter',
            'unit' => 'Unit', 'charge' => 'Charge', 'due_date' => 'Due date', 'days' => 'Days overdue',
            'age' => 'Age', 'remaining' => 'Remaining', 'total' => 'Total', 'month' => 'Month',
            'expected' => 'Due', 'collected' => 'Collected', 'difference' => 'Difference', 'number' => 'Receipt no.',
            'received_on' => 'Received on', 'amount' => 'Amount', 'status' => 'Status', 'issued' => 'Issued',
            'voided' => 'Voided', 'void_reason' => 'Void reason', 'contract' => 'Contract', 'held' => 'Held',
            'settlement' => 'Settlement', 'draft' => 'Draft', 'finalized' => 'Final', 'none' => '—',
            'active' => 'Active', 'ended' => 'Ended', 'terminated' => 'Terminated', 'no_rows' => 'Nothing to show.',
            'deposits_note' => 'A deposit is owed back to the renter; it is not income.',
            'income_note' => 'Collected is what was paid toward charges, by the payment\'s received date, deposits '
                . 'left out.',
            'rent' => 'Rent', 'deposit' => 'Deposit', 'opening_balance' => 'Old balance', 'late_fee' => 'Late fee',
            'utility' => 'Utilities', 'maintenance' => 'Maintenance', 'other' => 'Other',
            'unit_statement' => 'Unit statement', 'year' => 'Year', 'expenses' => 'Expenses', 'net' => 'Net',
            'occupied' => 'Days let', 'occupancy' => 'Occupancy',
            'unit_note' => 'Net is collected less expenses. Days let are counted up to today.',
            '1_30' => '1–30 days', '31_60' => '31–60 days', '61_90' => '61–90 days', '91_plus' => 'Over 90 days',
        ],
    ];

    public function __construct(
        private readonly DocumentIssuer $issuer,
        private readonly ReportPdfRenderer $renderer,
        private readonly AccountLogos $logos
    ) {
    }

    /**
     * @param array<string, mixed> $view what Reports returned for `$report`
     * @return array{string, string} the CSV text and its file name
     */
    public function csv(string $report, array $view): array
    {
        $table = $this->table($report, $view);
        return [ReportDocument::csv($table), $table->filename . '.csv'];
    }

    /**
     * @param array<string, mixed> $view what Reports returned for `$report`
     * @return array{string, string} the PDF bytes and their file name
     */
    public function pdf(string $report, array $view): array
    {
        $table = $this->table($report, $view);
        $locale = $this->locale();
        $logo = $this->logos->picture($this->logos->current());
        $html = ReportDocument::html($table, $this->issuer->displayName() ?? '', $locale, $logo?->forPaper());
        return [$this->renderer->render($html, $locale === 'ar'), $table->filename . '.pdf'];
    }

    /** @param array<string, mixed> $view */
    public function table(string $report, array $view): ReportTable
    {
        $t = self::LABELS[$this->locale()];
        $currency = self::text($view['currency'] ?? '');
        $rows = self::rows($view);
        $column = static fn (string $key, bool $end = false): array => ['label' => $t[$key], 'end' => $end];
        $label = static fn (string $key): string => $t[$key] ?? $key;
        return match ($report) {
            'overdue' => new ReportTable(
                $t['overdue'],
                'overdue ' . self::text($view['as_of'] ?? ''),
                $currency,
                [$t['as_of'] . ': ' . DateText::day(self::text($view['as_of'] ?? ''), $this->locale())],
                [
                    $column('renter'), $column('unit'), $column('charge'), $column('due_date'),
                    $column('days', true), $column('age'), $column('remaining', true),
                ],
                array_map(static fn (array $row): array => [
                    self::text($row['renter']['name'] ?? ''),
                    self::text($row['unit']['name'] ?? ''),
                    self::text($row['charge']['description'] ?? '') !== ''
                        ? self::text($row['charge']['description'])
                        : $label(self::text($row['charge']['type'] ?? 'other')),
                    self::text($row['charge']['due_date'] ?? ''),
                    self::text($row['days_overdue'] ?? ''),
                    $label(self::text($row['bucket'] ?? '')),
                    self::minor($row['remaining'] ?? null),
                ], $rows),
                [
                    ...array_map(
                        static fn (string $bucket): array => [
                            $t['total'] . ': ' . $label($bucket), '', '', '', '', '',
                            self::minor(self::field($view, 'buckets')[$bucket] ?? null),
                        ],
                        array_keys(Reports::BUCKETS)
                    ),
                    [$t['total'], '', '', '', '', '', self::minor($view['total'] ?? null)],
                ],
                $t['no_rows']
            ),
            'income' => new ReportTable(
                $t['income'],
                'income ' . self::text(self::field($view, 'filters')['from'] ?? '') . ' '
                    . self::text(self::field($view, 'filters')['to'] ?? ''),
                $currency,
                [
                    $t['period'] . ': ' . $this->period(self::field($view, 'filters')),
                    $t['income_note'],
                ],
                [$column('month'), $column('expected', true), $column('collected', true), $column('difference', true)],
                array_map(static fn (array $row): array => [
                    self::text($row['month'] ?? ''),
                    self::minor($row['expected'] ?? null),
                    self::minor($row['collected'] ?? null),
                    self::minor($row['difference'] ?? null),
                ], $rows),
                [[
                    $t['total'],
                    self::minor(self::field($view, 'total')['expected'] ?? null),
                    self::minor(self::field($view, 'total')['collected'] ?? null),
                    self::minor(self::field($view, 'total')['difference'] ?? null),
                ]],
                $t['no_rows']
            ),
            'receipts' => new ReportTable(
                $t['receipts'],
                'receipts ' . self::text(self::field($view, 'filters')['from'] ?? '') . ' '
                    . self::text(self::field($view, 'filters')['to'] ?? ''),
                $currency,
                [
                    $t['period'] . ': ' . $this->period(self::field($view, 'filters')),
                ],
                [
                    $column('number'), $column('received_on'), $column('renter'), $column('status'),
                    $column('void_reason'), $column('amount', true),
                ],
                array_map(static fn (array $row): array => [
                    self::text($row['number'] ?? ''),
                    self::text($row['received_on'] ?? ''),
                    self::text($row['renter']['name'] ?? ''),
                    $label(self::text($row['status'] ?? '')),
                    self::text($row['void_reason'] ?? ''),
                    self::minor($row['amount'] ?? null),
                ], $rows),
                [
                    [
                        $t['total'] . ': ' . $t['issued'], '', self::text(self::field($view, 'issued')['count'] ?? 0),
                        '', '', self::minor(self::field($view, 'issued')['amount'] ?? null),
                    ],
                    [
                        $t['total'] . ': ' . $t['voided'], '', self::text(self::field($view, 'voided')['count'] ?? 0),
                        '', '', self::minor(self::field($view, 'voided')['amount'] ?? null),
                    ],
                ],
                $t['no_rows']
            ),
            'deposits' => new ReportTable(
                $t['deposits'],
                'deposits ' . self::text($view['as_of'] ?? ''),
                $currency,
                [
                    $t['as_of'] . ': ' . DateText::day(self::text($view['as_of'] ?? ''), $this->locale()),
                    $t['deposits_note'],
                ],
                [
                    $column('renter'), $column('unit'), $column('contract'), $column('status'),
                    $column('settlement'), $column('held', true),
                ],
                array_map(static fn (array $row): array => [
                    self::text($row['renter']['name'] ?? ''),
                    self::text($row['unit']['name'] ?? ''),
                    self::text($row['contract']['start_date'] ?? '') . ' – '
                        . self::text($row['contract']['end_date'] ?? ''),
                    $label(self::text($row['contract']['status'] ?? '')),
                    $label(self::text($row['settlement']['status'] ?? 'none')),
                    self::minor($row['held'] ?? null),
                ], $rows),
                [[$t['total'], '', '', '', '', self::minor($view['total'] ?? null)]],
                $t['no_rows']
            ),
            'unit' => $this->unitTable($view),
            default => throw new InvalidArgumentException('Unknown report: ' . $report),
        };
    }

    /** @param array<string, mixed> $view what UnitStatement returned */
    private function unitTable(array $view): ReportTable
    {
        $t = self::LABELS[$this->locale()];
        $column = static fn (string $key, bool $end = false): array => ['label' => $t[$key], 'end' => $end];
        $total = self::field($view, 'total');
        $unit = self::text(self::field($view, 'unit')['name'] ?? '');
        $year = self::text($view['year'] ?? '');
        $percent = $total['occupancy_percent'] ?? null;
        return new ReportTable(
            $t['unit_statement'] . ': ' . $unit,
            'unit ' . $unit . ' ' . $year,
            self::text($view['currency'] ?? ''),
            [
                $t['year'] . ': ' . $year,
                $t['occupancy'] . ': ' . (is_int($percent) ? $percent . '%' : '—'),
                $t['unit_note'],
            ],
            [
                $column('month'), $column('expected', true), $column('collected', true), $column('expenses', true),
                $column('net', true), $column('occupied', true),
            ],
            array_map(static fn (array $row): array => [
                self::text($row['month'] ?? ''),
                self::minor($row['expected'] ?? null),
                self::minor($row['collected'] ?? null),
                self::minor($row['expenses'] ?? null),
                self::minor($row['net'] ?? null),
                self::text($row['occupied_days'] ?? '') . ' / ' . self::text($row['days'] ?? ''),
            ], self::rows($view)),
            [[
                $t['total'],
                self::minor($total['expected'] ?? null),
                self::minor($total['collected'] ?? null),
                self::minor($total['expenses'] ?? null),
                self::minor($total['net'] ?? null),
                self::text($total['occupied_days'] ?? '') . ' / ' . self::text($total['days'] ?? ''),
            ]],
            $t['no_rows']
        );
    }

    /** @param array<mixed> $filters `from` and `to` as days or as months */
    private function period(array $filters): string
    {
        $locale = $this->locale();
        $from = self::text($filters['from'] ?? '');
        $to = self::text($filters['to'] ?? '');
        if (strlen($from) !== 7) {
            return DateText::period($from, $to, $locale);
        }
        $first = DateText::month($from, $locale);
        $last = DateText::month($to, $locale);
        if ($from === $to) {
            return $first;
        }
        return $locale === 'en' ? $first . ' – ' . $last : 'من ' . $first . ' إلى ' . $last;
    }

    private function locale(): string
    {
        return $this->issuer->locale() === 'en' ? 'en' : 'ar';
    }

    /**
     * @param array<string, mixed> $view
     * @return list<array<string, mixed>>
     */
    private static function rows(array $view): array
    {
        $rows = [];
        foreach (is_array($view['rows'] ?? null) ? $view['rows'] : [] as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /**
     * @param array<string, mixed> $view
     * @return array<mixed>
     */
    private static function field(array $view, string $key): array
    {
        return is_array($view[$key] ?? null) ? $view[$key] : [];
    }

    private static function minor(mixed $money): ?int
    {
        return is_array($money) && is_int($money['amount'] ?? null) ? $money['amount'] : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : (is_int($value) ? (string) $value : '');
    }
}
