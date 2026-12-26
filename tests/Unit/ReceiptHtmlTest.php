<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Billing\Application\ReceiptHtml;

/** The receipt PDF's HTML (PLAN T5.4): built from the snapshot alone, escaped, and loading nothing from outside. */
final class ReceiptHtmlTest extends TestCase
{
    public function testTheArabicReceiptMatchesTheSavedSnapshot(): void
    {
        self::assertStringEqualsFile(
            __DIR__ . '/snapshots/receipt-ar.html',
            ReceiptHtml::render(self::snapshot(), false) . "\n"
        );
    }

    public function testEveryValueIsEscapedAndNothingOutsideIsReferenced(): void
    {
        $snapshot = self::snapshot();
        $snapshot['renter']['name'] = '<img src="https://evil.example/x.png">';
        $snapshot['issuer']['name'] = '"><script>alert(1)</script>';
        $snapshot['payment']['reference'] = '<a href="file:///etc/passwd">x</a>';
        $snapshot['lines'][0]['description'] = '<link rel="stylesheet" href="//evil.example/a.css">';
        $html = ReceiptHtml::render($snapshot, false);

        foreach (['<img', '<script', '<a ', '<link', 'href="', 'src="', 'url(', '@import'] as $markup) {
            self::assertStringNotContainsString($markup, $html);
        }
        self::assertStringContainsString('&lt;img src=&quot;https://evil.example/x.png&quot;&gt;', $html);
    }

    public function testTheCheckLinkAndItsQrCodeArePrintedOnlyWhenGiven(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><rect width="1" height="1"/></svg>';
        $url = 'https://example.test/app/verify/AAAAAAAAAAAAAAAAAAAAAA';
        $html = ReceiptHtml::render(self::snapshot(), false, ['url' => $url, 'qr_svg' => $svg]);

        self::assertStringContainsString('src="data:image/svg+xml;base64,' . base64_encode($svg) . '"', $html);
        self::assertStringContainsString('<span dir="ltr">' . $url . '</span>', $html);
        self::assertStringContainsString('التحقق من الإيصال', $html);
        self::assertSame(1, substr_count($html, 'src="'), 'The QR code is the only image, and it is inline.');
        self::assertStringNotContainsString('data:image', ReceiptHtml::render(self::snapshot(), false));

        $english = self::snapshot();
        $english['issuer']['locale'] = 'en';
        $html = ReceiptHtml::render($english, false, ['url' => $url . '"><script>', 'qr_svg' => $svg]);
        self::assertStringContainsString('Check this receipt', $html);
        self::assertStringNotContainsString('<script>', $html);

        $html = ReceiptHtml::render(self::snapshot(), false, ['url' => $url, 'qr_svg' => null]);
        self::assertStringContainsString($url, $html);
        self::assertStringNotContainsString('<img', $html, 'A link too long for a QR code is printed alone.');
    }

    public function testAVoidedReceiptSaysSoAndEnglishIssuersGetEnglishLabels(): void
    {
        $snapshot = self::snapshot();
        self::assertStringContainsString('هذا الإيصال ملغي.', ReceiptHtml::render($snapshot, true));
        self::assertStringNotContainsString('هذا الإيصال ملغي.', ReceiptHtml::render($snapshot, false));

        $snapshot['issuer']['locale'] = 'en';
        $html = ReceiptHtml::render($snapshot, true);
        self::assertSame('en', ReceiptHtml::locale($snapshot));
        self::assertStringContainsString('<html lang="en" dir="ltr">', $html);
        self::assertStringContainsString('Payment receipt', $html);
        self::assertStringContainsString('This receipt is void.', $html);
        self::assertStringContainsString('هذا الإيصال ليس فاتورة ضريبية. · This receipt is not a tax invoice.', $html);
    }

    public function testTheReceiptCarriesTheAmountInWordsTheLogoAndRoomToSign(): void
    {
        $logo = ['uri' => 'data:image/png;base64,AA==', 'width' => 200, 'height' => 100];
        $html = ReceiptHtml::render(self::snapshot(), false, null, $logo);
        self::assertStringContainsString('src="data:image/png;base64,AA=="', $html);
        self::assertStringContainsString(' لا غير', $html);
        self::assertStringContainsString('التوقيع', $html);
        self::assertStringContainsString('class="line"', $html);

        // A void receipt is not signed.
        $void = ReceiptHtml::render(self::snapshot(), true, null, $logo);
        self::assertStringNotContainsString('class="line"', $void);
        self::assertStringContainsString('أحمد', $void, 'It still says who approved it.');
    }

    /** @return array<string, mixed> */
    private static function snapshot(): array
    {
        return [
            'version' => 1,
            'number' => 'RCPT-2026-000007',
            'issued_on' => '2026-12-14',
            'issuer' => ['name' => 'عقارات النيل', 'locale' => 'ar'],
            'renter' => ['id' => '01RENTERAAAAAAAAAAAAAAAAAA', 'name' => 'منى علي'],
            'contracts' => [['id' => '01CONTRACTAAAAAAAAAAAAAAAA', 'unit' => 'شقة 4']],
            'payment' => [
                'id' => '01PAYMENTAAAAAAAAAAAAAAAAA',
                'received_on' => '2026-12-01',
                'method' => 'instapay',
                'reference' => 'IP-55120',
            ],
            'currency' => 'EGP',
            'amount' => 1250050,
            'lines' => [
                [
                    'charge_id' => '01CHARGEAAAAAAAAAAAAAAAAAA', 'type' => 'deposit', 'description' => null,
                    'period_start' => null, 'period_end' => null, 'due_date' => '2026-12-01',
                    'contract_id' => '01CONTRACTAAAAAAAAAAAAAAAA', 'unit' => 'شقة 4', 'amount' => 1000000,
                ],
                [
                    'charge_id' => '01CHARGEBBBBBBBBBBBBBBBBBB', 'type' => 'rent', 'description' => null,
                    'period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'due_date' => '2027-01-01',
                    'contract_id' => '01CONTRACTAAAAAAAAAAAAAAAA', 'unit' => 'شقة 4', 'amount' => 200000,
                ],
            ],
            'unallocated' => 50050,
            'approved_at' => '2026-12-14T10:00:00Z',
            'approved_by' => 'أحمد المالك',
            'replaces' => null,
        ];
    }
}
