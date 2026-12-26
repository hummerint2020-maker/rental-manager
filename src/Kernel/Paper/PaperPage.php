<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Paper;

/**
 * The one look of every printed document (receipt, statements, reports): a band with who issued it and what it is,
 * the body, and a footer with the page number. It loads nothing from outside and uses the bundled font only. mPDF
 * reads a small part of CSS, so the layout is tables and the sides are written per direction.
 */
final class PaperPage
{
    /**
     * @param string $issuer who issues the document, as text
     * @param string $title what it is, as text
     * @param string $detail one line under the title, as text
     * @param string $body HTML the caller has already escaped
     */
    public static function html(string $locale, string $issuer, string $title, string $detail, string $body): string
    {
        $locale = $locale === 'en' ? 'en' : 'ar';
        $rtl = $locale === 'ar';
        [$start, $end] = $rtl ? ['right', 'left'] : ['left', 'right'];
        $page = $rtl ? 'صفحة {PAGENO} من {nbpg}' : 'Page {PAGENO} of {nbpg}';
        return '<html lang="' . $locale . '" dir="' . ($rtl ? 'rtl' : 'ltr') . '"><head><style>'
            . 'body{font-family:plexsansarabic;font-size:10pt;color:#1e293b}'
            . 'table{width:100%;border-collapse:collapse}'
            . 'td,th{text-align:' . $start . ';vertical-align:top}'
            . '.end{text-align:' . $end . ';white-space:nowrap}'
            . '.band td{background-color:#125951;color:#ffffff;padding:14px 18px;vertical-align:middle}'
            . '.issuer{font-size:15pt;font-weight:bold}.title{font-size:13pt;font-weight:bold}'
            . '.sub{color:#d6ebe7;font-size:9pt}.muted{color:#475569;font-size:9pt}'
            . '.sum{margin-top:14px}.sum td{background-color:#eef7f5;padding:12px 18px;vertical-align:middle}'
            . '.sum .figure{font-size:19pt;font-weight:bold;color:#0d3b37}'
            . '.facts{margin-top:12px}.facts td{padding:5px 18px 5px 18px;width:50%}'
            . '.rows{margin-top:14px}.rows th{background-color:#eef7f5;color:#0d3b37;font-size:9pt;padding:7px 8px}'
            . '.rows td{padding:7px 8px;border-bottom:0.2mm solid #e2e8f0}'
            . '.rows .total td{background-color:#eef7f5;font-weight:bold;border-bottom:none}'
            . '.void td{background-color:#fef2f2;color:#991b1b;font-weight:bold;padding:10px 18px}'
            . '.note{margin-top:14px;color:#475569;font-size:9pt}'
            . '</style></head><body>'
            . '<htmlpagefooter name="page"><div style="text-align:center;font-size:8pt;color:#475569">' . $page
            . '</div></htmlpagefooter><sethtmlpagefooter name="page" value="on" />'
            . '<table class="band"><tr><td class="issuer">' . self::e($issuer) . '</td><td class="end">'
            . '<span class="title">' . self::e($title) . '</span>'
            . ($detail === '' ? '' : '<br><span class="sub">' . self::e($detail) . '</span>')
            . '</td></tr></table>' . $body . '</body></html>';
    }

    /** The figure the reader looks for first. */
    public static function sum(string $label, string $figure): string
    {
        return '<table class="sum"><tr><td>' . self::e($label) . '</td><td class="end figure">' . self::e($figure)
            . '</td></tr></table>';
    }

    /**
     * Short facts, two to a line.
     *
     * @param list<array{string, string}> $facts label and value, as text
     */
    public static function facts(array $facts): string
    {
        $html = '';
        foreach (array_chunk($facts, 2) as $pair) {
            $html .= '<tr>';
            foreach ($pair as [$label, $value]) {
                $html .= '<td><span class="muted">' . self::e($label) . '</span><br><strong>' . self::e($value)
                    . '</strong></td>';
            }
            $html .= (count($pair) === 1 ? '<td></td>' : '') . '</tr>';
        }
        return $html === '' ? '' : '<table class="facts">' . $html . '</table>';
    }

    /**
     * Escaped text. The fonts have no glyph for the left-to-right mark that keeps a minus in front of its number, so
     * the mark becomes the markup that does the same.
     */
    public static function e(string $value): string
    {
        $html = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $html = (string) preg_replace('/\x{200E}(-[\d,.]*\d)/u', '<bdo dir="ltr">$1</bdo>', $html);
        return str_replace(["\u{200E}", "\u{200F}"], '', $html);
    }
}
