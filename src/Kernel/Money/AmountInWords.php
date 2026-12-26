<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Money;

/**
 * An amount written out in words, as cheques and paper receipts carry it, so a changed digit shows. Arabic follows
 * the usual cheque form in the nominative: the counted noun changes with the last two digits (ثلاثة جنيهات، أحد عشر
 * جنيهًا، مائة جنيه) and a number loses its final nun before its noun (مائتا جنيه). A negative amount, a currency
 * without words here or an amount of a billion or more gives '' and the caller leaves the line out.
 */
final class AmountInWords
{
    /** Singular, dual, plural (3 to 10) and accusative singular (11 to 99); true when the noun is feminine. */
    private const ARABIC = [
        'EGP' => [
            ['جنيه مصري', 'جنيهان مصريان', 'جنيهات مصرية', 'جنيهًا مصريًا', false],
            ['قرش', 'قرشان', 'قروش', 'قرشًا', false],
        ],
        'SAR' => [
            ['ريال سعودي', 'ريالان سعوديان', 'ريالات سعودية', 'ريالًا سعوديًا', false],
            ['هللة', 'هللتان', 'هللات', 'هللة', true],
        ],
        'AED' => [
            ['درهم إماراتي', 'درهمان إماراتيان', 'دراهم إماراتية', 'درهمًا إماراتيًا', false],
            ['فلس', 'فلسان', 'فلوس', 'فلسًا', false],
        ],
        'QAR' => [
            ['ريال قطري', 'ريالان قطريان', 'ريالات قطرية', 'ريالًا قطريًا', false],
            ['درهم', 'درهمان', 'دراهم', 'درهمًا', false],
        ],
        'USD' => [
            ['دولار أمريكي', 'دولاران أمريكيان', 'دولارات أمريكية', 'دولارًا أمريكيًا', false],
            ['سنت', 'سنتان', 'سنتات', 'سنتًا', false],
        ],
        'EUR' => [
            ['يورو', 'يورو', 'يورو', 'يورو', false],
            ['سنت', 'سنتان', 'سنتات', 'سنتًا', false],
        ],
        'GBP' => [
            ['جنيه إسترليني', 'جنيهان إسترلينيان', 'جنيهات إسترلينية', 'جنيهًا إسترلينيًا', false],
            ['بنس', 'بنسان', 'بنسات', 'بنسًا', false],
        ],
    ];

    private const ENGLISH = [
        'EGP' => ['Egyptian pound', 'Egyptian pounds', 'piastre', 'piastres'],
        'SAR' => ['Saudi riyal', 'Saudi riyals', 'halala', 'halalas'],
        'AED' => ['UAE dirham', 'UAE dirhams', 'fils', 'fils'],
        'QAR' => ['Qatari riyal', 'Qatari riyals', 'dirham', 'dirhams'],
        'USD' => ['US dollar', 'US dollars', 'cent', 'cents'],
        'EUR' => ['euro', 'euros', 'cent', 'cents'],
        'GBP' => ['pound sterling', 'pounds sterling', 'penny', 'pence'],
    ];

    /** Nouns the thousands and millions are counted in, in the same four forms. */
    private const SCALES = [
        1_000_000 => ['مليون', 'مليونان', 'ملايين', 'مليونًا', false],
        1_000 => ['ألف', 'ألفان', 'آلاف', 'ألفًا', false],
    ];

    private const UNITS = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة'];
    private const UNITS_FEMININE = ['', 'واحدة', 'اثنتان', 'ثلاث', 'أربع', 'خمس', 'ست', 'سبع', 'ثمان', 'تسع', 'عشر'];
    private const TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
    private const HUNDREDS = [
        '', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة',
    ];

    private const ENGLISH_UNITS = [
        '', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
        'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen',
    ];
    private const ENGLISH_TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    public static function of(int $minor, string $currency, string $locale): string
    {
        if ($minor <= 0 || $minor >= 100_000_000_000 || !isset(self::ARABIC[$currency])) {
            return '';
        }
        [$major, $rest] = [intdiv($minor, 100), $minor % 100];
        if ($locale === 'en') {
            [$one, $many, $cent, $cents] = self::ENGLISH[$currency];
            $words = implode(' and ', array_filter([
                $major === 0 ? '' : self::english($major) . ' ' . ($major === 1 ? $one : $many),
                $rest === 0 ? '' : self::english($rest) . ' ' . ($rest === 1 ? $cent : $cents),
            ]));
            return ucfirst($words) . ' only';
        }
        [$noun, $fraction] = self::ARABIC[$currency];
        return 'فقط ' . implode(' و', array_filter([
            $major === 0 ? '' : self::counted($major, $noun),
            $rest === 0 ? '' : self::counted($rest, $fraction),
        ])) . ' لا غير';
    }

    /** @param array{string, string, string, string, bool} $noun */
    private static function counted(int $number, array $noun): string
    {
        [$one, $two, $few, $many, $feminine] = $noun;
        if ($number === 1) {
            return $one . ' ' . ($feminine ? 'واحدة' : 'واحد');
        }
        if ($number === 2 && $two !== $one) {
            return $two;
        }
        $tail = $number % 100;
        $form = match (true) {
            $tail >= 3 && $tail <= 10 => $few,
            $tail >= 11 => $many,
            default => $one,
        };
        // Right before their noun مائتان، ألفان and مليونان lose their nun, and ألفًا and مليونًا their tanween.
        $words = (string) preg_replace(
            ['/(مائت|ألف|مليون)ان$/u', '/(ألف|مليون)ًا$/u'],
            ['$1ا', '$1'],
            self::arabic($number, $feminine)
        );
        return $words . ' ' . $form;
    }

    private static function arabic(int $number, bool $feminine): string
    {
        $parts = [];
        foreach (self::SCALES as $size => $noun) {
            $count = intdiv($number, $size);
            if ($count > 0) {
                $parts[] = $count === 1 ? $noun[0] : self::counted($count, $noun);
                $number %= $size;
            }
        }
        $hundreds = intdiv($number, 100);
        if ($hundreds > 0) {
            $parts[] = self::HUNDREDS[$hundreds];
            $number %= 100;
        }
        if ($number > 0) {
            $parts[] = self::belowHundred($number, $feminine);
        }
        return implode(' و', $parts);
    }

    private static function belowHundred(int $number, bool $feminine): string
    {
        $units = $feminine ? self::UNITS_FEMININE : self::UNITS;
        $ten = $feminine ? 'عشرة' : 'عشر';
        if ($number <= 10) {
            return $units[$number];
        }
        if ($number === 11) {
            return ($feminine ? 'إحدى ' : 'أحد ') . $ten;
        }
        if ($number === 12) {
            return ($feminine ? 'اثنتا ' : 'اثنا ') . $ten;
        }
        if ($number < 20) {
            return ($feminine && $number === 18 ? 'ثماني' : $units[$number - 10]) . ' ' . $ten;
        }
        $unit = $number % 10;
        return ($unit === 0 ? '' : $units[$unit] . ' و') . self::TENS[intdiv($number, 10)];
    }

    private static function english(int $number): string
    {
        foreach ([1_000_000 => 'million', 1_000 => 'thousand', 100 => 'hundred'] as $size => $name) {
            if ($number >= $size) {
                $rest = $number % $size;
                return self::english(intdiv($number, $size)) . ' ' . $name
                    . ($rest === 0 ? '' : ($rest < 100 ? ' and ' : ' ') . self::english($rest));
            }
        }
        if ($number < 20) {
            return self::ENGLISH_UNITS[$number];
        }
        $unit = $number % 10;
        return self::ENGLISH_TENS[intdiv($number, 10)] . ($unit === 0 ? '' : '-' . self::ENGLISH_UNITS[$unit]);
    }
}
