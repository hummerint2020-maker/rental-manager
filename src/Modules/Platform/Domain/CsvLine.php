<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Domain;

/**
 * One CSV line of a data export (RFC 4180, LF line ends). A text cell that a spreadsheet would read as a formula
 * gets a leading apostrophe; numbers, including negative amounts, are left as they are.
 */
final class CsvLine
{
    /** @param list<string> $cells */
    public static function format(array $cells): string
    {
        return implode(',', array_map(self::cell(...), $cells)) . "\n";
    }

    private static function cell(string $value): string
    {
        $formula = $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)
            && preg_match('/^-?\d+(\.\d+)?$/D', $value) !== 1;
        if ($formula) {
            $value = "'" . $value;
        }
        return strpbrk($value, ",\"\r\n") === false ? $value : '"' . str_replace('"', '""', $value) . '"';
    }
}
