<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Mail\MailPage;

final class MailPageTest extends TestCase
{
    public function testTheMailNamesItsSenderEscapesEverythingAndLoadsNothing(): void
    {
        $html = MailPage::html(
            'ar',
            'عقارات <b>النيل</b>',
            '<script>alert(1)</script>',
            MailPage::paragraph('<img src="https://evil.example/x.png">'),
            ['url' => 'https://example.test/app/?a=1&b="><i>', 'label' => 'افتح <i>'],
            'السبب <u>'
        );
        foreach (['<script', '<img', '<b>', '<i>', '<u>', 'src="', 'url(', '<link'] as $markup) {
            self::assertStringNotContainsString($markup, $html);
        }
        self::assertStringContainsString('عقارات &lt;b&gt;النيل&lt;/b&gt;', $html);
        self::assertStringContainsString('dir="rtl"', $html);
        self::assertSame(3, substr_count($html, 'https://example.test/app/?a=1&amp;b='), 'The button and its copy.');
    }

    public function testWithoutASenderTheAppSignsAndWithoutAButtonThereIsNoLink(): void
    {
        $html = MailPage::html('en', '', 'Hello', MailPage::paragraph('Text'));
        self::assertStringContainsString('Rental Manager', $html);
        self::assertStringContainsString('dir="ltr"', $html);
        self::assertStringNotContainsString('<a ', $html);
        self::assertStringContainsString('مدير الإيجارات', MailPage::html('ar', '', 'أهلًا', ''));
    }
}
