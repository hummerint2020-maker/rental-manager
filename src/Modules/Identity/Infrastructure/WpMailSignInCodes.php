<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Mail\MailPage;
use RentalManager\Modules\Identity\Application\SignInCodeSender;
use RuntimeException;

/** Sends sign-in codes through wp_mail, so the site's own mail setup delivers them. */
final class WpMailSignInCodes implements SignInCodeSender
{
    private const TEXT = [
        'ar' => [
            'subject' => 'رمز الدخول إلى مدير الإيجارات',
            'title' => 'رمز الدخول الخاص بك',
            'valid' => 'الرمز صالح لمدة 10 دقائق ولمرة واحدة.',
            'footer' => 'إن لم تطلب هذا الرمز فتجاهل هذه الرسالة؛ لا يستطيع أحد الدخول دون الرمز.',
        ],
        'en' => [
            'subject' => 'Your Rental Manager sign-in code',
            'title' => 'Your sign-in code',
            'valid' => 'The code works once, for 10 minutes.',
            'footer' => 'If you did not ask for it, ignore this email; nobody can sign in without the code.',
        ],
    ];

    public function email(string $to, string $code, string $locale): void
    {
        $text = self::TEXT[$locale] ?? self::TEXT['ar'];
        $body = '<p dir="ltr" style="margin:0 0 16px;padding:14px;background:#eef7f5;border-radius:8px;'
            . 'text-align:center;font-size:30px;font-weight:bold;letter-spacing:8px;color:#0d3b37">'
            . esc_html($code) . '</p>' . MailPage::paragraph($text['valid']);
        $html = MailPage::html($locale, '', $text['title'], $body, null, $text['footer']);
        if (!wp_mail($to, $text['subject'], $html, ['Content-Type: text/html; charset=UTF-8'])) {
            throw new RuntimeException('wp_mail could not send a sign-in code.');
        }
    }
}
