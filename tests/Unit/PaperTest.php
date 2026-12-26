<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Money\AmountInWords;
use RentalManager\Kernel\Money\MoneyText;
use RentalManager\Kernel\Paper\PaperPage;
use RentalManager\Kernel\Time\DateText;
use RentalManager\Modules\Settings\Domain\AccountSettings;

/** How amounts, dates and the page itself read on printed documents. */
final class PaperTest extends TestCase
{
    public function testAmountsAreWrittenAsTheAppWritesThem(): void
    {
        self::assertSame("7,000\u{A0}ج.م.", MoneyText::format(700000, 'EGP', 'ar'));
        self::assertSame("12,500.50\u{A0}ج.م.", MoneyText::format(1250050, 'EGP', 'ar'));
        self::assertSame("0.05\u{A0}EGP", MoneyText::format(5, 'EGP', 'en'));
        self::assertSame("-1,250\u{A0}EGP", MoneyText::format(-125000, 'EGP', 'en'));
        self::assertSame("\u{200E}-1,250\u{A0}ج.م.", MoneyText::format(-125000, 'EGP', 'ar'));
        self::assertSame("10\u{A0}USD", MoneyText::format(1000, 'USD', 'ar'));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function periods(): iterable
    {
        yield 'a whole month' => ['2026-02-01', '2026-02-28', 'فبراير 2026', 'February 2026'];
        yield 'a leap February' => ['2028-02-01', '2028-02-29', 'فبراير 2028', 'February 2028'];
        yield 'February short of its leap day' => [
            '2028-02-01', '2028-02-28', 'من 1 إلى 28 فبراير 2028', '1 – 28 February 2028',
        ];
        yield 'part of a month' => ['2026-12-01', '2026-12-20', 'من 1 إلى 20 ديسمبر 2026', '1 – 20 December 2026'];
        yield 'one year' => ['2026-01-15', '2026-02-14', 'من 15 يناير إلى 14 فبراير 2026',
            '15 January – 14 February 2026'];
        yield 'two years' => ['2026-12-15', '2027-01-14', 'من 15 ديسمبر 2026 إلى 14 يناير 2027',
            '15 December 2026 – 14 January 2027'];
        yield 'one day' => ['2026-02-01', '2026-02-01', '1 فبراير 2026', '1 February 2026'];
        yield 'no end' => ['2026-02-01', '', '1 فبراير 2026', '1 February 2026'];
        yield 'not dates' => ['soon', '', 'soon', 'soon'];
    }

    #[DataProvider('periods')]
    public function testPeriodsReadInWords(string $start, string $end, string $arabic, string $english): void
    {
        self::assertSame($arabic, DateText::period($start, $end, 'ar'));
        self::assertSame($english, DateText::period($start, $end, 'en'));
    }

    public function testMonthsReadInWordsAndOtherTextIsLeftAlone(): void
    {
        self::assertSame('ديسمبر 2026', DateText::month('2026-12', 'ar'));
        self::assertSame('2026-13', DateText::month('2026-13', 'ar'));
        self::assertSame('2026-02-30', DateText::day('2026-02-30', 'ar'));
        self::assertSame('', DateText::day('', 'en'));
    }

    public function testThePageEscapesItsHeadingAndKeepsTheMinusInFront(): void
    {
        $html = PaperPage::html('ar', '<script>', 'كشف "حساب"', '<b>', PaperPage::facts([['<i>', '<u>']]));
        foreach (['<script>', '<b>', '<i>', '<u>', 'src="', 'href="', 'url('] as $markup) {
            self::assertStringNotContainsString($markup, $html);
        }
        self::assertStringContainsString('dir="rtl"', $html);
        self::assertStringContainsString('صفحة {PAGENO} من {nbpg}', $html);
        self::assertSame(
            "<bdo dir=\"ltr\">-1,250.50</bdo>\u{A0}ج.م.",
            PaperPage::e(MoneyText::format(-125050, 'EGP', 'ar'))
        );
        self::assertSame('شقة', PaperPage::e("\u{200F}شقة\u{200E}"));
    }

    /** @return iterable<string, array{int, string, string, string}> */
    public static function amounts(): iterable
    {
        yield 'one' => [100, 'EGP', 'فقط جنيه مصري واحد لا غير', 'One Egyptian pound only'];
        yield 'two' => [200, 'EGP', 'فقط جنيهان مصريان لا غير', 'Two Egyptian pounds only'];
        yield 'three to ten' => [300, 'EGP', 'فقط ثلاثة جنيهات مصرية لا غير', 'Three Egyptian pounds only'];
        yield 'eleven to ninety nine' => [
            1100, 'EGP', 'فقط أحد عشر جنيهًا مصريًا لا غير', 'Eleven Egyptian pounds only',
        ];
        yield 'two hundred before its noun' => [
            20000, 'EGP', 'فقط مائتا جنيه مصري لا غير', 'Two hundred Egyptian pounds only',
        ];
        yield 'thousands' => [600000, 'EGP', 'فقط ستة آلاف جنيه مصري لا غير', 'Six thousand Egyptian pounds only'];
        yield 'eleven thousand before its noun' => [
            1100000, 'EGP', 'فقط أحد عشر ألف جنيه مصري لا غير', 'Eleven thousand Egyptian pounds only',
        ];
        yield 'every part' => [
            1234567, 'EGP',
            'فقط اثنا عشر ألفًا وثلاثمائة وخمسة وأربعون جنيهًا مصريًا وسبعة وستون قرشًا لا غير',
            'Twelve thousand three hundred and forty-five Egyptian pounds and sixty-seven piastres only',
        ];
        yield 'less than one' => [50, 'EGP', 'فقط خمسون قرشًا لا غير', 'Fifty piastres only'];
        yield 'a feminine fraction' => [
            118, 'SAR', 'فقط ريال سعودي واحد وثماني عشرة هللة لا غير', 'One Saudi riyal and eighteen halalas only',
        ];
        yield 'nothing' => [0, 'EGP', '', ''];
        yield 'negative' => [-100, 'EGP', '', ''];
        yield 'a currency without words' => [100, 'JPY', '', ''];
        yield 'a billion' => [100_000_000_000, 'EGP', '', ''];
    }

    #[DataProvider('amounts')]
    public function testAmountsReadInWords(int $minor, string $currency, string $arabic, string $english): void
    {
        self::assertSame($arabic, AmountInWords::of($minor, $currency, 'ar'));
        self::assertSame($english, AmountInWords::of($minor, $currency, 'en'));
    }

    public function testEveryAccountCurrencyHasWords(): void
    {
        foreach (AccountSettings::CURRENCIES as $currency) {
            self::assertNotSame('', AmountInWords::of(12345, $currency, 'ar'), $currency);
            self::assertNotSame('', AmountInWords::of(12345, $currency, 'en'), $currency);
        }
    }

    public function testTheLogoFitsTheHeadingWhateverItsShape(): void
    {
        $page = static fn (int $width, int $height): string => PaperPage::html(
            'ar',
            'x',
            'y',
            '',
            '',
            ['uri' => 'data:image/png;base64,AA==', 'width' => $width, 'height' => $height]
        );
        self::assertStringContainsString('width:32mm;height:8mm', $page(400, 100));
        self::assertStringContainsString('width:14mm;height:14mm', $page(240, 240));
        self::assertStringContainsString('width:7mm;height:14mm', $page(100, 200));
        self::assertStringNotContainsString('<img', $page(0, 200));
        self::assertStringNotContainsString('<img', PaperPage::html('ar', 'x', 'y', '', ''));
    }
}
