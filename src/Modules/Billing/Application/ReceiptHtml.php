<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Kernel\Money\AmountInWords;
use RentalManager\Kernel\Money\MoneyText;
use RentalManager\Kernel\Paper\PaperPage;
use RentalManager\Kernel\Time\DateText;

/**
 * The receipt as HTML for the PDF (PLAN T5.4), built only from the snapshot so the PDF never changes with later
 * edits. Every value is escaped; the template loads nothing from outside and uses the bundled font only. Labels
 * follow the issuer's locale saved in the snapshot; the "not a tax invoice" line is always in both languages.
 * Its look comes from PaperPage, and amounts and dates are written as the app writes them, with Latin digits.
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
            'total' => 'الإجمالي', 'received' => 'المبلغ المستلم',
            'signature' => 'التوقيع', 'voided' => 'هذا الإيصال ملغي.',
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
            'total' => 'Total', 'received' => 'Amount received',
            'signature' => 'Signature', 'voided' => 'This receipt is void.',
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
     * @param array{uri: string, width: int, height: int}|null $logo the issuer's logo as an inline picture
     */
    public static function render(
        array $snapshot,
        bool $voided,
        ?array $check = null,
        ?array $logo = null
    ): string {
        $locale = self::locale($snapshot);
        $t = self::LABELS[$locale];
        $currency = self::text($snapshot['currency'] ?? '');
        $issuer = self::map($snapshot['issuer'] ?? null);
        $renter = self::map($snapshot['renter'] ?? null);
        $payment = self::map($snapshot['payment'] ?? null);
        $method = self::text($payment['method'] ?? '');

        $approver = self::text($snapshot['approved_by'] ?? '');
        $facts = [
            [$t['received_from'], self::text($renter['name'] ?? '')],
            [$t['received_on'], DateText::day(self::text($payment['received_on'] ?? ''), $locale)],
            [$t['method'], $method === '' ? '—' : ($t[$method] ?? $t['other'])],
            [$t['reference'], self::text($payment['reference'] ?? '')],
            [$t['issued_on'], DateText::day(self::text($snapshot['issued_on'] ?? ''), $locale)],
            [$t['replaces'], self::text($snapshot['replaces'] ?? '')],
            // Otherwise the name stands beside the line to sign on; a void receipt is not signed.
            [$t['approved_by'], $voided ? $approver : ''],
        ];
        $facts = array_values(array_filter($facts, static fn (array $fact): bool => $fact[1] !== ''));

        $rows = '';
        foreach (is_array($snapshot['lines'] ?? null) ? $snapshot['lines'] : [] as $line) {
            $line = self::map($line);
            $type = self::text($line['type'] ?? '');
            $description = self::text($line['description'] ?? '');
            $label = self::e($description !== '' ? $description : ($t[$type] ?? $t['other']));
            $start = self::text($line['period_start'] ?? '');
            if ($start !== '' && $type !== 'deposit') {
                $period = DateText::period($start, self::text($line['period_end'] ?? ''), $locale);
                $label .= '<br><span class="muted">' . self::e($period) . '</span>';
            }
            $rows .= '<tr><td>' . $label . '</td><td>' . self::e(self::text($line['unit'] ?? '')) . '</td>'
                . '<td class="end">' . self::money($line['amount'] ?? 0, $currency, $locale) . '</td></tr>';
        }
        $unallocated = is_int($snapshot['unallocated'] ?? null) ? $snapshot['unallocated'] : 0;
        if ($unallocated > 0) {
            $rows .= '<tr><td>' . self::e($t['credit']) . '</td><td></td><td class="end">'
                . self::money($unallocated, $currency, $locale) . '</td></tr>';
        }
        $amount = is_int($snapshot['amount'] ?? null) ? $snapshot['amount'] : 0;
        $body = ($voided ? '<table class="void"><tr><td>' . self::e($t['voided']) . '</td></tr></table>' : '')
            . PaperPage::sum(
                $t['received'],
                MoneyText::format($amount, $currency, $locale),
                AmountInWords::of($amount, $currency, $locale)
            )
            . PaperPage::facts($facts)
            . '<table class="rows"><thead><tr><th>' . self::e($t['for']) . '</th><th>' . self::e($t['unit'])
            . '</th><th class="end">' . self::e($t['amount']) . '</th></tr></thead><tbody>' . $rows
            . '<tr class="total"><td>' . self::e($t['total']) . '</td><td></td><td class="end">'
            . self::money($amount, $currency, $locale) . '</td></tr></tbody></table>'
            . ($voided ? '' : PaperPage::signature($t['approved_by'], $approver, $t['signature']))
            . ($check === null ? '' : self::check($check, $t))
            . '<p class="note">' . self::e(self::NOT_TAX_INVOICE) . '</p>';
        return PaperPage::html(
            $locale,
            self::text($issuer['name'] ?? ''),
            $t['title'],
            $t['number'] . ': ' . self::text($snapshot['number'] ?? ''),
            $body,
            $logo
        );
    }

    /**
     * @param array{url: string, qr_svg: ?string} $check
     * @param array<string, string> $t
     */
    private static function check(array $check, array $t): string
    {
        $image = '';
        if ($check['qr_svg'] !== null) {
            $image = '<td style="width:32mm"><img src="'
                . self::e('data:image/svg+xml;base64,' . base64_encode($check['qr_svg']))
                . '" width="28mm" height="28mm" alt=""></td>';
        }
        return '<table style="margin-top:18px"><tr>' . $image . '<td style="vertical-align:middle"><strong>'
            . self::e($t['check']) . '</strong><br>'
            . '<span class="muted">' . self::e($t['check_hint']) . '</span><br>' . self::ltr($check['url'])
            . '</td></tr></table>';
    }

    private static function money(mixed $amount, string $currency, string $locale): string
    {
        return self::e(MoneyText::format(is_int($amount) ? $amount : 0, $currency, $locale));
    }

    private static function ltr(string $value): string
    {
        return '<span dir="ltr">' . self::e($value) . '</span>';
    }

    private static function e(string $value): string
    {
        return PaperPage::e($value);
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
