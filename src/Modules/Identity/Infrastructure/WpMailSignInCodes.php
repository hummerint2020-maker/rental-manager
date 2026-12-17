<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Modules\Identity\Application\SignInCodeSender;
use RuntimeException;

/** Sends sign-in codes through wp_mail, so the site's own mail setup delivers them. */
final class WpMailSignInCodes implements SignInCodeSender
{
    private const TEXT = [
        'ar' => [
            'subject' => 'رمز الدخول إلى مدير الإيجارات',
            'lines' => [
                'رمز الدخول الخاص بك هو: %s',
                'الرمز صالح لمدة 10 دقائق ولمرة واحدة.',
                'إن لم تطلب هذا الرمز فتجاهل هذه الرسالة؛ لا يستطيع أحد الدخول دون الرمز.',
            ],
        ],
        'en' => [
            'subject' => 'Your Rental Manager sign-in code',
            'lines' => [
                'Your sign-in code is: %s',
                'The code works once, for 10 minutes.',
                'If you did not ask for it, ignore this email; nobody can sign in without the code.',
            ],
        ],
    ];

    public function email(string $to, string $code, string $locale): void
    {
        $text = self::TEXT[$locale] ?? self::TEXT['ar'];
        $dir = $locale === 'en' ? 'ltr' : 'rtl';
        $body = '';
        foreach ($text['lines'] as $index => $line) {
            $strong = '<strong dir="ltr" style="font-size:20px;letter-spacing:4px">' . esc_html($code) . '</strong>';
            $value = $index === 0 ? sprintf(esc_html($line), $strong) : esc_html($line);
            $body .= '<p style="margin:0 0 16px">' . $value . '</p>';
        }
        $html = '<!DOCTYPE html><html lang="' . esc_attr($locale) . '" dir="' . $dir . '"><head>'
            . '<meta charset="UTF-8"><title>' . esc_html($text['subject']) . '</title></head>'
            . '<body style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.6;color:#0f172a">'
            . $body . '</body></html>';
        if (!wp_mail($to, $text['subject'], $html, ['Content-Type: text/html; charset=UTF-8'])) {
            throw new RuntimeException('wp_mail could not send a sign-in code.');
        }
    }
}
