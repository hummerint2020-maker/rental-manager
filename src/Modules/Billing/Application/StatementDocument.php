<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Money\MoneyText;
use RentalManager\Kernel\Paper\PaperPage;
use RentalManager\Kernel\Time\DateText;

/**
 * The renter statement as CSV and as HTML for the PDF (PLAN T5.8), in the account's document language. Amounts
 * in the CSV are in major units with two decimals; a positive balance is what the renter owes. Every value is escaped,
 * the HTML loads nothing from outside and uses the bundled font only, and CSV text cells that a spreadsheet would
 * read as a formula get a leading apostrophe.
 */
final class StatementDocument
{
    /** @var array<string, array<string, string>> */
    private const LABELS = [
        'ar' => [
            'title' => 'كشف حساب', 'renter' => 'المستأجر', 'period' => 'الفترة', 'from_start' => 'من البداية',
            'date' => 'التاريخ', 'description' => 'البيان', 'debit' => 'المستحق', 'credit' => 'المدفوع',
            'balance' => 'الرصيد', 'opening' => 'الرصيد في بداية الفترة', 'closing' => 'الرصيد في نهاية الفترة',
            'totals' => 'الإجمالي', 'owed' => 'الرصيد هو ما على المستأجر في كل تاريخ، والسالب مبلغ دفعه مقدمًا.',
            'charge' => 'مستحق', 'waiver' => 'إعفاء', 'payment' => 'دفعة', 'credit_used' => 'من رصيد المستأجر',
            'reversal' => 'إلغاء دفعة', 'opening_credit' => 'رصيد لصالح المستأجر',
            'opening_deposit' => 'تأمين محصّل بالفعل', 'deposit_application' => 'من التأمين',
            'rent' => 'إيجار', 'deposit' => 'تأمين', 'opening_balance' => 'رصيد قديم', 'late_fee' => 'غرامة تأخير',
            'utility' => 'مرافق', 'maintenance' => 'صيانة', 'other' => 'أخرى', 'instapay' => 'إنستاباي',
            'bank_transfer' => 'تحويل بنكي', 'wallet' => 'محفظة إلكترونية', 'cash' => 'نقدًا',
        ],
        'en' => [
            'title' => 'Statement of account', 'renter' => 'Renter', 'period' => 'Period',
            'from_start' => 'From the start', 'date' => 'Date', 'description' => 'Description', 'debit' => 'Due',
            'credit' => 'Paid', 'balance' => 'Balance', 'opening' => 'Opening balance',
            'closing' => 'Closing balance', 'totals' => 'Totals',
            'owed' => 'The balance is what the renter owes on each date; a negative one is paid ahead.',
            'charge' => 'Charge', 'waiver' => 'Waived', 'payment' => 'Payment', 'credit_used' => 'From credit',
            'reversal' => 'Payment reversed', 'opening_credit' => 'Credit in the renter\'s favour',
            'opening_deposit' => 'Deposit already held', 'deposit_application' => 'From the deposit',
            'rent' => 'Rent', 'deposit' => 'Deposit', 'opening_balance' => 'Old balance', 'late_fee' => 'Late fee',
            'utility' => 'Utilities', 'maintenance' => 'Maintenance', 'other' => 'Other', 'instapay' => 'InstaPay',
            'bank_transfer' => 'Bank transfer', 'wallet' => 'Mobile wallet', 'cash' => 'Cash',
        ],
    ];

    /** @param array<string, mixed> $statement as RenterStatements::statement() returns it */
    public static function csv(array $statement, string $locale): string
    {
        $locale = $locale === 'en' ? 'en' : 'ar';
        $t = self::LABELS[$locale];
        $csv = "\u{FEFF}";
        $write = static function (array $row) use (&$csv): void {
            $csv .= implode(',', array_map(self::cell(...), $row)) . "\n";
        };
        $write([$t['date'], $t['description'], $t['debit'], $t['credit'], $t['balance']]);
        $opening = self::amount($statement['opening_balance']);
        $write([self::text($statement['from'] ?? ''), $t['opening'], '', '', $opening]);
        foreach (self::lines($statement) as $line) {
            $write([
                self::text($line['date'] ?? ''),
                self::safe(self::describe($line, $t, $locale)),
                self::amount($line['debit'] ?? null),
                self::amount($line['credit'] ?? null),
                self::amount($line['balance'] ?? null),
            ]);
        }
        $write([
            self::text($statement['to'] ?? ''),
            $t['closing'],
            self::amount($statement['total_debit']),
            self::amount($statement['total_credit']),
            self::amount($statement['closing_balance']),
        ]);
        return $csv;
    }

    /**
     * @param array<string, mixed> $statement as RenterStatements::statement() returns it
     * @param array{uri: string, width: int, height: int}|null $logo
     */
    public static function html(array $statement, string $issuer, string $locale, ?array $logo = null): string
    {
        $locale = $locale === 'en' ? 'en' : 'ar';
        $t = self::LABELS[$locale];
        $currency = self::text($statement['currency'] ?? '');
        $renter = is_array($statement['renter'] ?? null) ? $statement['renter'] : [];
        $from = self::text($statement['from'] ?? '');
        $to = self::text($statement['to'] ?? '');
        $period = $from === ''
            ? $t['from_start'] . ($locale === 'en' ? ' to ' : ' إلى ') . DateText::day($to, $locale)
            : DateText::period($from, $to, $locale);
        $rows = self::row('', $t['opening'], ['', '', $statement['opening_balance']], $currency, $locale);
        foreach (self::lines($statement) as $line) {
            $rows .= self::row(
                DateText::day(self::text($line['date'] ?? ''), $locale),
                self::describe($line, $t, $locale),
                [$line['debit'] ?? null, $line['credit'] ?? null, $line['balance'] ?? null],
                $currency,
                $locale
            );
        }
        $rows .= self::row(
            '',
            $t['totals'],
            [$statement['total_debit'], $statement['total_credit'], $statement['closing_balance']],
            $currency,
            $locale,
            ' class="total"'
        );
        $body = PaperPage::sum($t['closing'], self::money($statement['closing_balance'], $currency, $locale))
            . PaperPage::facts([[$t['renter'], self::text($renter['name'] ?? '')], [$t['period'], $period]])
            . '<table class="rows"><thead><tr><th style="width:19%">' . self::e($t['date']) . '</th><th>'
            . self::e($t['description']) . '</th><th class="end">' . self::e($t['debit']) . '</th><th class="end">'
            . self::e($t['credit']) . '</th><th class="end">' . self::e($t['balance']) . '</th></tr></thead><tbody>'
            . $rows . '</tbody></table><p class="note">' . self::e($t['owed']) . '</p>';
        return PaperPage::html($locale, $issuer, $t['title'], '', $body, $logo);
    }

    /** @param list<mixed> $amounts */
    private static function row(
        string $date,
        string $text,
        array $amounts,
        string $currency,
        string $locale,
        string $class = ''
    ): string {
        $cells = '';
        foreach ($amounts as $amount) {
            $cells .= '<td class="end">' . self::e(self::money($amount, $currency, $locale)) . '</td>';
        }
        return '<tr' . $class . '><td>' . self::e($date) . '</td><td>' . self::e($text) . '</td>' . $cells . '</tr>';
    }

    /**
     * @param array<string, mixed> $statement
     * @return list<array<string, mixed>>
     */
    private static function lines(array $statement): array
    {
        $lines = [];
        foreach (is_array($statement['lines'] ?? null) ? $statement['lines'] : [] as $line) {
            if (is_array($line)) {
                $lines[] = $line;
            }
        }
        return $lines;
    }

    /**
     * @param array<string, mixed> $line
     * @param array<string, string> $t
     */
    private static function describe(array $line, array $t, string $locale): string
    {
        $kind = self::text($line['kind'] ?? '');
        $charge = is_array($line['charge'] ?? null) ? $line['charge'] : null;
        if ($kind === 'charge' && $charge !== null) {
            return self::chargeLabel($charge, $t, $locale);
        }
        if ($kind === 'waiver' && $charge !== null) {
            $reason = self::text($line['reason'] ?? '');
            return $t['waiver'] . ': ' . self::chargeLabel($charge, $t, $locale)
                . ($reason === '' ? '' : ' (' . $reason . ')');
        }
        $transaction = is_array($line['transaction'] ?? null) ? $line['transaction'] : [];
        $label = match ($kind) {
            'credit' => $t['credit_used'],
            'reversal' => $t['reversal'],
            default => $t[$kind] ?? $t['payment'],
        };
        $method = self::text($transaction['method'] ?? '');
        $reference = self::text($transaction['reference'] ?? '');
        $details = array_filter([$method === '' ? '' : ($t[$method] ?? $t['other']), $reference]);
        if ($kind !== 'credit' && $details !== []) {
            $label .= ' (' . implode(' · ', $details) . ')';
        }
        $charges = [];
        foreach (is_array($line['charges'] ?? null) ? $line['charges'] : [] as $paid) {
            if (is_array($paid)) {
                $charges[] = self::chargeLabel($paid, $t, $locale);
            }
        }
        return $charges === [] ? $label : $label . ': ' . implode('، ', array_unique($charges));
    }

    /**
     * @param array<mixed> $charge
     * @param array<string, string> $t
     */
    private static function chargeLabel(array $charge, array $t, string $locale): string
    {
        $description = self::text($charge['description'] ?? '');
        $type = self::text($charge['type'] ?? '');
        $label = $description !== '' ? $description : ($t[$type] ?? $t['other']);
        $start = self::text($charge['period_start'] ?? '');
        if ($start === '' || $type === 'deposit') {
            return $label;
        }
        return $label . ' ' . DateText::period($start, self::text($charge['period_end'] ?? ''), $locale);
    }

    private static function amount(mixed $money): string
    {
        $minor = is_array($money) && is_int($money['amount'] ?? null) ? $money['amount'] : null;
        if ($minor === null) {
            return '';
        }
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        return $sign . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function money(mixed $money, string $currency, string $locale): string
    {
        $minor = is_array($money) ? ($money['amount'] ?? null) : null;
        return is_int($minor) ? MoneyText::format($minor, $currency, $locale) : '';
    }

    /** One CSV cell, quoted when it holds a separator, a quote, a space or a line break. */
    private static function cell(string $value): string
    {
        return strpbrk($value, ",\"\r\n ") === false ? $value : '"' . str_replace('"', '""', $value) . '"';
    }

    /** A text cell that would start a formula in a spreadsheet is kept as text. */
    private static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    private static function e(string $value): string
    {
        return PaperPage::e($value);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : (is_int($value) ? (string) $value : '');
    }
}
