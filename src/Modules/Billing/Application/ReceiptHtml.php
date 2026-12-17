<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/**
 * The receipt as HTML for the PDF (PLAN T5.4), built only from the snapshot so the PDF never changes with later
 * edits. Every value is escaped; the template loads nothing from outside and uses the bundled font only. Labels
 * follow the issuer's locale saved in the snapshot; the "not a tax invoice" line is always in both languages.
 * Amounts and dates use Latin digits in a left-to-right span so numbers read the same in both languages.
 * When the account has `receipts.qr` (PLAN T12.5) the receipt also carries its check link and that link as a QR
 * code, an SVG passed in as a data URI, so still nothing is loaded from outside.
 */
final class ReceiptHtml
{
    /** @var array<string, array<string, string>> */
    private const LABELS = [
        'ar' => [
            'title' => 'إيصال استلام', 'number' => 'رقم الإيصال', 'issued_on' => 'تاريخ الإصدار',
            'received_from' => 'استلمنا من', 'received_on' => 'تاريخ الاستلام', 'method' => 'طريقة الدفع',
            'reference' => 'المرجع', 'approved_by' => 'اعتمده', 'replaces' => 'بدلًا من الإيصال',
            'for' => 'مقابل', 'unit' => 'الوحدة', 'amount' => 'المبلغ', 'credit' => 'محفوظ رصيدًا',
            'total' => 'الإجمالي', 'voided' => 'هذا الإيصال ملغي.',
            'rent' => 'إيجار', 'deposit' => 'تأمين', 'opening_balance' => 'رصيد قديم', 'late_fee' => 'غرامة تأخير',
            'other' => 'أخرى', 'instapay' => 'إنستاباي', 'bank_transfer' => 'تحويل بنكي',
            'wallet' => 'محفظة إلكترونية', 'cash' => 'نقدًا',
            'check' => 'التحقق من الإيصال',
            'check_hint' => 'امسح الرمز أو افتح الرابط للتأكد من أن هذا الإيصال صادر فعلًا.',
        ],
        'en' => [
            'title' => 'Payment receipt', 'number' => 'Receipt number', 'issued_on' => 'Issued on',
            'received_from' => 'Received from', 'received_on' => 'Date received', 'method' => 'Method',
            'reference' => 'Reference', 'approved_by' => 'Approved by', 'replaces' => 'Replaces receipt',
            'for' => 'For', 'unit' => 'Unit', 'amount' => 'Amount', 'credit' => 'Kept as credit',
            'total' => 'Total', 'voided' => 'This receipt is void.',
            'rent' => 'Rent', 'deposit' => 'Deposit', 'opening_balance' => 'Old balance', 'late_fee' => 'Late fee',
            'other' => 'Other', 'instapay' => 'InstaPay', 'bank_transfer' => 'Bank transfer',
            'wallet' => 'Mobile wallet', 'cash' => 'Cash',
            'check' => 'Check this receipt',
            'check_hint' => 'Scan the code or open the link to check that this receipt is real.',
        ],
    ];

    private const NOT_TAX_INVOICE = 'هذا الإيصال ليس فاتورة ضريبية. · This receipt is not a tax invoice.';

    /** @param array<string, mixed> $snapshot */
    public static function locale(array $snapshot): string
    {
        $issuer = is_array($snapshot['issuer'] ?? null) ? $snapshot['issuer'] : [];
        return ($issuer['locale'] ?? 'ar') === 'en' ? 'en' : 'ar';
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array{url: string, qr_svg: ?string}|null $check the verification link and its QR code, or null for none
     */
    public static function render(array $snapshot, bool $voided, ?array $check = null): string
    {
        $locale = self::locale($snapshot);
        $t = self::LABELS[$locale];
        $currency = self::text($snapshot['currency'] ?? '');
        $issuer = self::map($snapshot['issuer'] ?? null);
        $renter = self::map($snapshot['renter'] ?? null);
        $payment = self::map($snapshot['payment'] ?? null);
        $method = self::text($payment['method'] ?? '');

        $facts = [
            [$t['received_from'], self::e(self::text($renter['name'] ?? ''))],
            [$t['received_on'], self::ltr(self::text($payment['received_on'] ?? ''))],
            [$t['method'], self::e($method === '' ? '—' : ($t[$method] ?? $t['other']))],
        ];
        $reference = self::text($payment['reference'] ?? '');
        if ($reference !== '') {
            $facts[] = [$t['reference'], self::ltr($reference)];
        }
        $facts[] = [$t['issued_on'], self::ltr(self::text($snapshot['issued_on'] ?? ''))];
        $approver = self::text($snapshot['approved_by'] ?? '');
        if ($approver !== '') {
            $facts[] = [$t['approved_by'], self::e($approver)];
        }
        $replaces = self::text($snapshot['replaces'] ?? '');
        if ($replaces !== '') {
            $facts[] = [$t['replaces'], self::ltr($replaces)];
        }

        $rows = '';
        foreach (is_array($snapshot['lines'] ?? null) ? $snapshot['lines'] : [] as $line) {
            $line = self::map($line);
            $type = self::text($line['type'] ?? '');
            $description = self::text($line['description'] ?? '');
            $label = self::e($description !== '' ? $description : ($t[$type] ?? $t['other']));
            $start = self::text($line['period_start'] ?? '');
            $end = self::text($line['period_end'] ?? '');
            if ($start !== '') {
                $period = $start . ($end !== '' ? ' – ' . $end : '');
                $label .= '<br><span class="muted">' . self::ltr($period) . '</span>';
            }
            $rows .= '<tr><td>' . $label . '</td><td>' . self::e(self::text($line['unit'] ?? '')) . '</td>'
                . '<td class="end">' . self::money($line['amount'] ?? 0, $currency) . '</td></tr>';
        }
        $unallocated = is_int($snapshot['unallocated'] ?? null) ? $snapshot['unallocated'] : 0;
        if ($unallocated > 0) {
            $rows .= '<tr><td>' . self::e($t['credit']) . '</td><td></td><td class="end">'
                . self::money($unallocated, $currency) . '</td></tr>';
        }

        $dir = $locale === 'ar' ? 'rtl' : 'ltr';
        [$alignStart, $alignEnd] = $dir === 'rtl' ? ['right', 'left'] : ['left', 'right'];
        $html = '<html lang="' . $locale . '" dir="' . $dir . '"><head><style>'
            . 'body{font-family:plexsansarabic;font-size:11pt;color:#17312e}'
            . 'h1{font-size:20pt;margin:0}.issuer{font-size:13pt;font-weight:bold}.muted{color:#586d68;font-size:9pt}'
            . '.total{font-size:22pt;font-weight:bold;margin:12px 0}.void{color:#b42318;font-weight:bold}'
            . 'table{width:100%;border-collapse:collapse;margin-top:12px}'
            . 'td,th{padding:6px;border-bottom:1px solid #ccd5d3}'
            . 'th{text-align:' . $alignStart . '}.end{text-align:' . $alignEnd . '}'
            . '.facts td{border:none;padding:3px 6px}.notice{margin-top:24px;color:#586d68;font-size:9pt}'
            . '</style></head><body>'
            . '<p class="issuer">' . self::e(self::text($issuer['name'] ?? '')) . '</p>'
            . '<h1>' . self::e($t['title']) . '</h1>'
            . '<p>' . self::e($t['number']) . ': ' . self::ltr(self::text($snapshot['number'] ?? '')) . '</p>';
        if ($voided) {
            $html .= '<p class="void">' . self::e($t['voided']) . '</p>';
        }
        $html .= '<p class="total">' . self::money($snapshot['amount'] ?? 0, $currency) . '</p><table class="facts">';
        foreach ($facts as [$label, $value]) {
            $html .= '<tr><td class="muted">' . self::e($label) . '</td><td>' . $value . '</td></tr>';
        }
        return $html . '</table><table><thead><tr><th>' . self::e($t['for']) . '</th><th>' . self::e($t['unit'])
            . '</th><th class="end">' . self::e($t['amount']) . '</th></tr></thead><tbody>' . $rows
            . '<tr><th>' . self::e($t['total']) . '</th><td></td><th class="end">'
            . self::money($snapshot['amount'] ?? 0, $currency) . '</th></tr></tbody></table>'
            . ($check === null ? '' : self::check($check, $t))
            . '<p class="notice">' . self::e(self::NOT_TAX_INVOICE) . '</p></body></html>';
    }

    /**
     * @param array{url: string, qr_svg: ?string} $check
     * @param array<string, string> $t
     */
    private static function check(array $check, array $t): string
    {
        $image = '';
        if ($check['qr_svg'] !== null) {
            $image = '<td style="width:30mm;border:none"><img src="'
                . self::e('data:image/svg+xml;base64,' . base64_encode($check['qr_svg']))
                . '" width="28mm" height="28mm" alt=""></td>';
        }
        return '<table style="margin-top:18px"><tr>' . $image . '<td style="border:none"><strong>'
            . self::e($t['check']) . '</strong><br>'
            . '<span class="muted">' . self::e($t['check_hint']) . '</span><br>' . self::ltr($check['url'])
            . '</td></tr></table>';
    }

    private static function money(mixed $amount, string $currency): string
    {
        $minor = is_int($amount) ? $amount : 0;
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        $cents = str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
        $value = $sign . number_format(intdiv($minor, 100)) . '.' . $cents;
        return self::ltr($value . ' ' . $currency);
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

    /** @return array<string, mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
