<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Money\MoneyText;
use RentalManager\Kernel\Paper\PaperPage;
use RentalManager\Kernel\Time\DateText;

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
}
