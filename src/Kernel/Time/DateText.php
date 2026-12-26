<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Time;

/**
 * Civil dates as a person reads them on paper, with the month in words and Latin digits. Every method takes the
 * stored text (YYYY-MM-DD, or YYYY-MM for a month) and gives back anything else unchanged.
 */
final class DateText
{
    /** @var array<string, list<string>> */
    private const MONTHS = [
        'ar' => [
            'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو',
            'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر',
        ],
        'en' => [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December',
        ],
    ];

    public static function day(string $date, string $locale): string
    {
        $parts = self::parts($date);
        return $parts === null ? $date : $parts[2] . ' ' . self::monthName($parts[1], $locale) . ' ' . $parts[0];
    }

    /** "ديسمبر 2026" for 2026-12. */
    public static function month(string $month, string $locale): string
    {
        $parts = self::parts($month . '-01');
        return $parts === null ? $month : self::monthName($parts[1], $locale) . ' ' . $parts[0];
    }

    /** A stretch of days: a whole calendar month by its name, a single day once, and no year or month twice. */
    public static function period(string $start, string $end, string $locale): string
    {
        $from = self::parts($start);
        $to = self::parts($end);
        if ($from === null || $to === null || $start === $end) {
            return self::day($from === null && $end !== '' ? $end : $start, $locale);
        }
        $sameMonth = $from[0] === $to[0] && $from[1] === $to[1];
        if ($sameMonth && $from[2] === 1 && $to[2] === (new LocalDate($start))->daysInMonth()) {
            return self::month(substr($start, 0, 7), $locale);
        }
        $first = match (true) {
            $sameMonth => (string) $from[2],
            $from[0] === $to[0] => $from[2] . ' ' . self::monthName($from[1], $locale),
            default => self::day($start, $locale),
        };
        $last = self::day($end, $locale);
        return $locale === 'en' ? $first . ' – ' . $last : 'من ' . $first . ' إلى ' . $last;
    }

    private static function monthName(int $month, string $locale): string
    {
        return self::MONTHS[$locale === 'en' ? 'en' : 'ar'][$month - 1];
    }

    /** @return array{int, int, int}|null */
    private static function parts(string $date): ?array
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) !== 1) {
            return null;
        }
        [$year, $month, $day] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        return checkdate($month, $day, $year) ? [$year, $month, $day] : null;
    }
}
