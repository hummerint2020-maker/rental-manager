<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Money;

/**
 * An amount in minor units as a person reads it on paper, written the way the app writes it: Latin digits, no
 * decimals on a whole amount, and in Arabic the short currency name (7,000 ج.م.) instead of its code.
 */
final class MoneyText
{
    /** Keeps the minus in front of its number inside right-to-left text. */
    private const LEFT_TO_RIGHT_MARK = "\u{200E}";

    /** @var array<string, string> */
    private const ARABIC = ['EGP' => 'ج.م.', 'SAR' => 'ر.س.', 'AED' => 'د.إ.', 'QAR' => 'ر.ق.'];

    public static function format(int $minor, string $currency, string $locale): string
    {
        $cents = abs($minor) % 100;
        $figure = number_format(intdiv(abs($minor), 100)) . ($cents === 0 ? '' : sprintf('.%02d', $cents));
        if ($minor < 0) {
            $figure = ($locale === 'en' ? '' : self::LEFT_TO_RIGHT_MARK) . '-' . $figure;
        }
        $name = $locale === 'en' ? $currency : (self::ARABIC[$currency] ?? $currency);
        return $figure . "\u{A0}" . $name;
    }
}
