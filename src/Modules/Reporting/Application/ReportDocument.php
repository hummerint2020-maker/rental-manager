<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Application;

/**
 * A report table as CSV and as HTML for the PDF (PLAN T10.2). CSV amounts are in major units with two decimals and
 * text that a spreadsheet would read as a formula gets a leading apostrophe; the CSV starts with a byte-order mark so
 * spreadsheets read the Arabic. The HTML escapes every value, loads nothing from outside and uses the bundled font.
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

    public static function html(ReportTable $table, string $issuer, string $locale): string
    {
        $dir = $locale === 'en' ? 'ltr' : 'rtl';
        [$alignStart, $alignEnd] = $dir === 'rtl' ? ['right', 'left'] : ['left', 'right'];
        $cells = static function (array $row, string $tag) use ($table): string {
            $html = '';
            foreach ($row as $index => $value) {
                $end = $table->columns[$index]['end'] ?? false;
                $text = is_int($value) ? self::money($value, $table->currency) : self::e($value ?? '');
                $html .= '<' . $tag . ($end ? ' class="end"' : '') . '>' . $text . '</' . $tag . '>';
            }
            return '<tr>' . $html . '</tr>';
        };
        $head = '';
        foreach ($table->columns as $column) {
            $head .= '<th' . ($column['end'] ? ' class="end"' : '') . '>' . self::e($column['label']) . '</th>';
        }
        $body = '';
        foreach ($table->rows as $row) {
            $body .= $cells($row, 'td');
        }
        if ($table->rows === [] && $table->empty !== null) {
            $body .= '<tr><td colspan="' . count($table->columns) . '" class="muted">' . self::e($table->empty)
                . '</td></tr>';
        }
        foreach ($table->footer as $row) {
            $body .= $cells($row, 'th');
        }
        $facts = '';
        foreach ($table->facts as $fact) {
            $facts .= '<p class="muted">' . self::e($fact) . '</p>';
        }
        return '<html lang="' . ($locale === 'en' ? 'en' : 'ar') . '" dir="' . $dir . '"><head><style>'
            . 'body{font-family:plexsansarabic;font-size:9.5pt;color:#17312e}'
            . 'h1{font-size:17pt;margin:0 0 4px}.issuer{font-size:12pt;font-weight:bold}'
            . '.muted{color:#586d68;font-size:9pt;margin:2px 0}'
            . 'table{width:100%;border-collapse:collapse;margin-top:10px}'
            . 'td,th{padding:4px;border-bottom:1px solid #ccd5d3;vertical-align:top}'
            . 'th{text-align:' . $alignStart . '}.end{text-align:' . $alignEnd . ';white-space:nowrap}'
            . '</style></head><body>'
            . '<p class="issuer">' . self::e($issuer) . '</p><h1>' . self::e($table->title) . '</h1>' . $facts
            . '<table><thead>' . '<tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></body></html>';
    }

    /** Minor units as a plain number with two decimals. */
    public static function amount(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);
        return $sign . intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function money(int $minor, string $currency): string
    {
        [$whole, $cents] = explode('.', ltrim(self::amount($minor), '-'));
        $formatted = ($minor < 0 ? '-' : '') . number_format((int) $whole) . '.' . $cents;
        return '<span dir="ltr">' . self::e($formatted . ' ' . $currency) . '</span>';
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
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
