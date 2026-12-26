<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Mail;

/**
 * The one look of every email the app sends: who it is from, what it says, one button, and why it came. Styles are
 * inline and the layout is a table because mail programs drop the rest; nothing is loaded from outside, so no image
 * waits for permission and nobody is tracked by opening it.
 */
final class MailPage
{
    private const APP = ['ar' => 'مدير الإيجارات', 'en' => 'Rental Manager'];
    private const COPY = [
        'ar' => 'إذا لم يعمل الزر فانسخ هذا الرابط في المتصفح:',
        'en' => 'If the button does not work, copy this link into your browser:',
    ];

    /**
     * @param string $locale "ar" or "en"
     * @param string $sender the account's name, or '' for the app itself
     * @param string $title what happened, as text
     * @param string $body HTML the caller has already escaped
     * @param array{url: string, label: string}|null $button
     * @param string $footer why the reader got this, as text
     */
    public static function html(
        string $locale,
        string $sender,
        string $title,
        string $body,
        ?array $button = null,
        string $footer = ''
    ): string {
        $locale = $locale === 'en' ? 'en' : 'ar';
        [$dir, $align] = $locale === 'en' ? ['ltr', 'left'] : ['rtl', 'right'];
        $cell = 'dir="' . $dir . '" align="' . $align . '" style="text-align:' . $align . ';padding:';
        $action = '';
        if ($button !== null) {
            $url = self::e($button['url']);
            $action = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 16px"><tr>'
                . '<td bgcolor="#125951" style="border-radius:8px"><a href="' . $url . '" style="display:inline-block;'
                . 'padding:13px 24px;color:#ffffff;font-weight:bold;text-decoration:none">'
                . self::e($button['label']) . '</a></td></tr></table>'
                . '<p style="margin:0;font-size:13px;color:#475569">' . self::COPY[$locale] . '<br>'
                . '<a href="' . $url . '" dir="ltr" style="color:#125951;word-break:break-all">' . $url . '</a></p>';
        }
        return '<!DOCTYPE html><html lang="' . $locale . '" dir="' . $dir . '"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . self::e($title)
            . '</title></head><body style="margin:0;padding:0;background:#f4f6f5">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f4f6f5"><tr>'
            . '<td align="center" style="padding:24px 12px"><table role="presentation" width="100%" cellpadding="0" '
            . 'cellspacing="0" bgcolor="#ffffff" style="max-width:560px;border:1px solid #e2e8f0;border-radius:12px;'
            . 'font-family:Tahoma,Arial,sans-serif;font-size:16px;line-height:1.7;color:#334155">'
            . '<tr><td ' . $cell . '18px 24px;background:#125951;color:#ffffff;font-size:17px;font-weight:bold;'
            . 'border-radius:11px 11px 0 0">' . self::e($sender === '' ? self::APP[$locale] : $sender) . '</td></tr>'
            . '<tr><td ' . $cell . '24px"><h1 style="margin:0 0 12px;font-size:20px;line-height:1.5;color:#0f172a">'
            . self::e($title) . '</h1>' . $body . $action . '</td></tr>'
            . ($footer === '' ? '' : '<tr><td ' . $cell . '14px 24px;border-top:1px solid #e2e8f0;font-size:13px;'
                . 'color:#475569">' . self::e($footer) . '</td></tr>')
            . '</table></td></tr></table></body></html>';
    }

    /** One paragraph of plain text. */
    public static function paragraph(string $text): string
    {
        return '<p style="margin:0 0 12px">' . self::e($text) . '</p>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
