<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure\Admin;

use RentalManager\Kernel\Mail\MailPage;

/** The first email a new owner gets: what was opened for them, the link that sets their password, and the way in. */
final class OwnerWelcomeMail
{
    private const SUBJECT = 'حسابك في مدير الإيجارات جاهز';

    public static function send(string $to, string $accountName, string $passwordLink): bool
    {
        $html = self::html($accountName, $passwordLink, home_url('/app/login'));
        return wp_mail($to, self::SUBJECT, $html, ['Content-Type: text/html; charset=UTF-8']);
    }

    public static function html(string $accountName, string $passwordLink, string $signInLink): string
    {
        $body = MailPage::paragraph(
            'فُتح لك حساب باسم «' . $accountName . '» لمتابعة الوحدات والمستأجرين والعقود والدفعات من مكان واحد.'
        ) . MailPage::paragraph('اختر كلمة مرور لحسابك لتبدأ:');
        return MailPage::html(
            'ar',
            '',
            self::SUBJECT,
            $body,
            ['url' => esc_url_raw($passwordLink), 'label' => 'اختيار كلمة المرور'],
            'بعدها ادخل بهذا البريد الإلكتروني من ' . $signInLink . ' وإذا انتهت صلاحية رابط كلمة المرور '
                . 'فاطلب من الصفحة نفسها رمز دخول يصلك على البريد.'
        );
    }
}
