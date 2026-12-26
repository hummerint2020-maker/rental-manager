<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Mail\MailPage;
use RentalManager\Modules\Identity\Application\SignInCodeSender;

/**
 * Sends the emails of sign-in without a password through wp_mail, so the site's own mail setup delivers them. A
 * failure is logged and not reported to the caller: an error answer only for logins that exist would name them.
 */
final class WpMailSignInCodes implements SignInCodeSender
{
    private const TEXT = [
        'ar' => [
            'subject' => 'رمز الدخول إلى مدير الإيجارات',
            'title' => 'رمز الدخول الخاص بك',
            'valid' => 'الرمز صالح لمدة 10 دقائق ولمرة واحدة.',
            'footer' => 'إن لم تطلب هذا الرمز فتجاهل هذه الرسالة؛ لا يستطيع أحد الدخول دون الرمز.',
            'password_subject' => 'رمز تغيير كلمة المرور في مدير الإيجارات',
            'password_title' => 'رمز تغيير كلمة المرور',
            'password_footer' => 'إن لم تطلب تغيير كلمة المرور فتجاهل هذه الرسالة ولا تعطِ الرمز لأحد. '
                . 'كلمة المرور الحالية لم تتغير.',
            'changed_title' => 'تغيّرت كلمة المرور',
            'changed_subject' => 'تغيّرت كلمة المرور في مدير الإيجارات',
            'changed' => 'تم اختيار كلمة مرور جديدة لحسابك، وخرج حسابك من كل الأجهزة الأخرى.',
            'changed_footer' => 'إن لم تكن أنت من غيّرها فاختر كلمة مرور جديدة الآن من «نسيت كلمة المرور؟» في صفحة '
                . 'الدخول، وغيّر كلمة مرور بريدك الإلكتروني أيضًا.',
        ],
        'en' => [
            'subject' => 'Your Rental Manager sign-in code',
            'title' => 'Your sign-in code',
            'valid' => 'The code works once, for 10 minutes.',
            'footer' => 'If you did not ask for it, ignore this email; nobody can sign in without the code.',
            'password_subject' => 'Your Rental Manager password code',
            'password_title' => 'Your code to choose a new password',
            'password_footer' => 'If you did not ask to change your password, ignore this email and give the code to '
                . 'nobody. Your current password has not changed.',
            'changed_title' => 'Your password was changed',
            'changed_subject' => 'Your Rental Manager password was changed',
            'changed' => 'A new password was chosen for your account, and it was signed out on every other device.',
            'changed_footer' => 'If this was not you, choose a new password now from “Forgot your password?” on the '
                . 'sign-in page, and change the password of your email too.',
        ],
    ];

    public function email(string $to, string $code, string $locale, bool $forPassword = false): void
    {
        $text = self::TEXT[$locale] ?? self::TEXT['ar'];
        $kind = $forPassword ? 'password_' : '';
        $body = '<p dir="ltr" style="margin:0 0 16px;padding:14px;background:#eef7f5;border-radius:8px;'
            . 'text-align:center;font-size:30px;font-weight:bold;letter-spacing:8px;color:#0d3b37">'
            . esc_html($code) . '</p>' . MailPage::paragraph($text['valid']);
        $html = MailPage::html($locale, '', $text[$kind . 'title'], $body, null, $text[$kind . 'footer']);
        self::send($to, $text[$kind . 'subject'], $html);
    }

    public function passwordChanged(string $to, string $locale): void
    {
        $text = self::TEXT[$locale] ?? self::TEXT['ar'];
        $body = MailPage::paragraph($text['changed']);
        $html = MailPage::html($locale, '', $text['changed_title'], $body, null, $text['changed_footer']);
        self::send($to, $text['changed_subject'], $html);
    }

    private static function send(string $to, string $subject, string $html): void
    {
        if (!wp_mail($to, $subject, $html, ['Content-Type: text/html; charset=UTF-8'])) {
            error_log('[rental-manager] a sign-in email was not sent; check the site\'s mail setup.');
        }
    }
}
