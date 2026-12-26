<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

use RentalManager\Kernel\Money\MoneyText;
use RentalManager\Kernel\Paper\PaperPage;
use RentalManager\Kernel\Time\DateText;

/**
 * A report table as CSV and as HTML for the PDF (PLAN T10.2). CSV amounts are in major units with two decimals and
 * text that a spreadsheet would read as a formula gets a leading apostrophe; the CSV starts with a byte-order mark so
 * spreadsheets read the Arabic. In the HTML every value is escaped, the look comes from PaperPage, and dates and
 * day counts are put in words; the CSV keeps them as they are stored so a spreadsheet can sort them.
 */
final class ReportDocument
{
    public static function csv(ReportTable $table): string
    {
        $csv = "\u{FEFF}";
        $write = static function (array $row) use (&$csv): void {
            $csv .= implode(',', array_map(self::cell(...), $row)) . "\n";
        };
        $write(array_map(static fn (array $column): string => $column['label'], $table->columns));
        foreach ([...$table->rows, ...$table->footer] as $row) {
            $write(array_map(
                static fn (string|int|null $value): string => is_int($value) ? self::amount($value) : self::safe(
                    $value ?? ''
                ),
                $row
            ));
        }
        return $csv;
    }

    /** @param array{uri: string, width: int, height: int}|null $logo */
    public static function html(ReportTable $table, string $issuer, string $locale, ?array $logo = null): string
    {
        $locale = $locale === 'en' ? 'en' : 'ar';
        $head = '';
        foreach ($table->columns as $column) {
            $head .= '<th' . ($column['end'] ? ' class="end"' : '') . '>' . self::e($column['label']) . '</th>';
        }
        $body = '';
        foreach ($table->rows as $row) {
            $body .= '<tr>' . self::cells($table, $row, $locale) . '</tr>';
        }
        if ($table->rows === [] && $table->empty !== null) {
            $body .= '<tr><td colspan="' . count($table->columns) . '" class="muted">' . self::e($table->empty)
                . '</td></tr>';
        }
        foreach ($table->footer as $row) {
            // A total's name runs over the empty cells after it instead of wrapping in the first column.
            $span = 1;
            while (($row[$span] ?? null) === '') {
                ++$span;
            }
            $body .= '<tr class="total"><td colspan="' . $span . '">'
                . self::e(is_string($row[0]) ? $row[0] : '') . '</td>'
                . self::cells($table, array_slice($row, $span, null, true), $locale) . '</tr>';
        }
        $facts = '';
        foreach ($table->facts as $fact) {
            $facts .= ($facts === '' ? '' : '<br>') . self::e($fact);
        }
        $page = ($facts === '' ? '' : '<p class="note">' . $facts . '</p>')
            . '<table class="rows"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table>';
        return PaperPage::html($locale, $issuer, $table->title, '', $page, $logo);
    }

    /** @param array<int, string|int|null> $row by column number */
    private static function cells(ReportTable $table, array $row, string $locale): string
    {
        $html = '';
        foreach ($row as $index => $value) {
            $text = is_int($value)
                ? MoneyText::format($value, $table->currency, $locale)
                : self::inWords($value ?? '', $locale);
            $end = $table->columns[$index]['end'] ?? false;
            $html .= '<td' . ($end ? ' class="end"' : '') . '>' . self::e($text) . '</td>';
        }
        return $html;
    }

    /** A stored date, month, stretch of dates or "3 / 31" as a person reads it; any other text as it is. */
    private static function inWords(string $value, string $locale): string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2}) – (\d{4}-\d{2}-\d{2})$/D', $value, $dates) === 1) {
            return DateText::period($dates[1], $dates[2], $locale);
        }
        if (preg_match('/^(\d+) \/ (\d+)$/D', $value, $days) === 1) {
            return $days[1] . ($locale === 'en' ? ' of ' : ' من ') . $days[2];
        }
        return strlen($value) === 7 ? DateText::month($value, $locale) : DateText::day($value, $locale);
    }

    /** Minor units as a plain number with two decimals. */
    public static function amount(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        return $sign . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** One CSV cell, quoted when it holds a separator, a quote, a space or a line break. */
    private static function cell(string $value): string
    {
        return strpbrk($value, ",\"\r\n ") === false ? $value : '"' . str_replace('"', '""', $value) . '"';
    }

    /** A text cell that would start a formula in a spreadsheet is kept as text. */
    private static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }

    private static function e(string $value): string
    {
        return PaperPage::e($value);
    }
}
