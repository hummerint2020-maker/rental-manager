<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/**
 * The renter statement as CSV and as HTML for the PDF (PLAN T5.8), in the account's document language. Amounts
 * are written in major units with two decimals; a positive balance is what the renter owes. Every value is escaped,
 * the HTML loads nothing from outside and uses the bundled font only, and CSV text cells that a spreadsheet would
 * read as a formula get a leading apostrophe.
 */
final class StatementDocument
{
    /** @var array<string, array<string, string>> */
    private const LABELS = [
        'ar' => [
            'title' => 'كشف حساب', 'renter' => 'المستأجر', 'period' => 'الفترة', 'from_start' => 'من البداية',
            'date' => 'التاريخ', 'description' => 'البيان', 'debit' => 'مدين', 'credit' => 'دائن',
            'balance' => 'الرصيد', 'opening' => 'الرصيد في بداية الفترة', 'closing' => 'الرصيد في نهاية الفترة',
            'totals' => 'الإجمالي', 'owed' => 'الموجب مبلغ على المستأجر، والسالب مدفوع مقدمًا.',
            'charge' => 'مستحق', 'waiver' => 'إعفاء', 'payment' => 'دفعة', 'credit_used' => 'من رصيد المستأجر',
            'reversal' => 'عكس دفعة', 'opening_credit' => 'رصيد لصالح المستأجر',
            'opening_deposit' => 'تأمين محصّل بالفعل', 'deposit_application' => 'من التأمين',
            'rent' => 'إيجار', 'deposit' => 'تأمين', 'opening_balance' => 'رصيد قديم', 'late_fee' => 'غرامة تأخير',
            'utility' => 'مرافق', 'maintenance' => 'صيانة', 'other' => 'أخرى', 'instapay' => 'إنستاباي',
            'bank_transfer' => 'تحويل بنكي', 'wallet' => 'محفظة إلكترونية', 'cash' => 'نقدًا',
        ],
        'en' => [
            'title' => 'Statement of account', 'renter' => 'Renter', 'period' => 'Period',
            'from_start' => 'From the start', 'date' => 'Date', 'description' => 'Description', 'debit' => 'Debit',
            'credit' => 'Credit', 'balance' => 'Balance', 'opening' => 'Opening balance',
            'closing' => 'Closing balance', 'totals' => 'Totals',
            'owed' => 'A positive balance is owed by the renter; a negative one is paid ahead.',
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
        $t = self::LABELS[$locale === 'en' ? 'en' : 'ar'];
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
                self::safe(self::describe($line, $t)),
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

    /** @param array<string, mixed> $statement as RenterStatements::statement() returns it */
    public static function html(array $statement, string $issuer, string $locale): string
    {
        $locale = $locale === 'en' ? 'en' : 'ar';
        $t = self::LABELS[$locale];
        $currency = self::text($statement['currency'] ?? '');
        $renter = is_array($statement['renter'] ?? null) ? $statement['renter'] : [];
        $from = self::text($statement['from'] ?? '');
        $period = ($from === '' ? self::e($t['from_start']) : self::ltr($from)) . ' – '
            . self::ltr(self::text($statement['to']));
        $rows = '<tr><td></td><td>' . self::e($t['opening']) . '</td><td></td><td></td><td class="end">'
            . self::money($statement['opening_balance'], $currency) . '</td></tr>';
        foreach (self::lines($statement) as $line) {
            $rows .= '<tr><td>' . self::ltr(self::text($line['date'] ?? '')) . '</td><td>'
                . self::e(self::describe($line, $t)) . '</td><td class="end">'
                . self::money($line['debit'] ?? null, $currency) . '</td><td class="end">'
                . self::money($line['credit'] ?? null, $currency) . '</td><td class="end">'
                . self::money($line['balance'] ?? null, $currency) . '</td></tr>';
        }
        $rows .= '<tr><th></th><th>' . self::e($t['totals']) . '</th><th class="end">'
            . self::money($statement['total_debit'], $currency) . '</th><th class="end">'
            . self::money($statement['total_credit'], $currency) . '</th><th class="end">'
            . self::money($statement['closing_balance'], $currency) . '</th></tr>';

        $dir = $locale === 'ar' ? 'rtl' : 'ltr';
        [$alignStart, $alignEnd] = $dir === 'rtl' ? ['right', 'left'] : ['left', 'right'];
        return '<html lang="' . $locale . '" dir="' . $dir . '"><head><style>'
            . 'body{font-family:plexsansarabic;font-size:10pt;color:#17312e}'
            . 'h1{font-size:18pt;margin:0}.issuer{font-size:13pt;font-weight:bold}.muted{color:#586d68;font-size:9pt}'
            . '.closing{font-size:16pt;font-weight:bold;margin:10px 0}'
            . 'table{width:100%;border-collapse:collapse;margin-top:12px}'
            . 'td,th{padding:5px;border-bottom:1px solid #ccd5d3;vertical-align:top}'
            . 'th{text-align:' . $alignStart . '}.end{text-align:' . $alignEnd . ';white-space:nowrap}'
            . '.facts td{border:none;padding:3px 6px}'
            . '</style></head><body>'
            . '<p class="issuer">' . self::e($issuer) . '</p>'
            . '<h1>' . self::e($t['title']) . '</h1><table class="facts">'
            . '<tr><td class="muted">' . self::e($t['renter']) . '</td><td>'
            . self::e(self::text($renter['name'] ?? '')) . '</td></tr>'
            . '<tr><td class="muted">' . self::e($t['period']) . '</td><td>' . $period . '</td></tr></table>'
            . '<p class="closing">' . self::e($t['closing']) . ': '
            . self::money($statement['closing_balance'], $currency) . '</p>'
            . '<table><thead><tr><th>' . self::e($t['date']) . '</th><th>' . self::e($t['description'])
            . '</th><th class="end">' . self::e($t['debit']) . '</th><th class="end">' . self::e($t['credit'])
            . '</th><th class="end">' . self::e($t['balance']) . '</th></tr></thead><tbody>' . $rows
            . '</tbody></table><p class="muted">' . self::e($t['owed']) . '</p></body></html>';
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
    private static function describe(array $line, array $t): string
    {
        $kind = self::text($line['kind'] ?? '');
        $charge = is_array($line['charge'] ?? null) ? $line['charge'] : null;
        if ($kind === 'charge' && $charge !== null) {
            return self::chargeLabel($charge, $t);
        }
        if ($kind === 'waiver' && $charge !== null) {
            $reason = self::text($line['reason'] ?? '');
            return $t['waiver'] . ': ' . self::chargeLabel($charge, $t) . ($reason === '' ? '' : ' (' . $reason . ')');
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
                $charges[] = self::chargeLabel($paid, $t);
            }
        }
        return $charges === [] ? $label : $label . ': ' . implode('، ', array_unique($charges));
    }

    /**
     * @param array<mixed> $charge
     * @param array<string, string> $t
     */
    private static function chargeLabel(array $charge, array $t): string
    {
        $description = self::text($charge['description'] ?? '');
        $type = self::text($charge['type'] ?? '');
        $label = $description !== '' ? $description : ($t[$type] ?? $t['other']);
        $start = self::text($charge['period_start'] ?? '');
        $end = self::text($charge['period_end'] ?? '');
        return $start === '' ? $label : $label . ' ' . $start . ($end !== '' ? ' – ' . $end : '');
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

    private static function money(mixed $money, string $currency): string
    {
        $value = self::amount($money);
        if ($value === '') {
            return '';
        }
        [$whole, $cents] = explode('.', ltrim($value, '-'));
        $formatted = (str_starts_with($value, '-') ? '-' : '') . number_format((int) $whole) . '.' . $cents;
        return self::ltr($formatted . ' ' . $currency);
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

    private static function ltr(string $value): string
    {
        return '<span dir="ltr">' . self::e($value) . '</span>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : (is_int($value) ? (string) $value : '');
    }
}
