<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Infrastructure;

use RentalManager\Kernel\Mail\MailPage;
use RentalManager\Modules\Notifications\Application\NotificationChannel;
use RentalManager\Modules\Notifications\Domain\EmailMessage;
use RuntimeException;

/**
 * Sends through wp_mail, so the site's own mail setup (an SMTP plugin or the host's mailer) delivers it. The body
 * is the shared MailPage.
 */
final class WpMailChannel implements NotificationChannel
{
    public function send(EmailMessage $message): void
    {
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        if (!wp_mail($message->to, $message->subject, self::html($message), $headers)) {
            throw new RuntimeException('wp_mail could not send a notification email.');
        }
    }

    public static function html(EmailMessage $message): string
    {
        $button = $message->appPath === null ? null : [
            'url' => esc_url_raw(home_url('/app/' . ltrim($message->appPath, '/'))),
            'label' => $message->buttonLabel ?? $message->subject,
        ];
        return MailPage::html(
            $message->locale,
            $message->sender,
            $message->subject,
            implode('', array_map(MailPage::paragraph(...), $message->paragraphs)),
            $button,
            $message->footer
        );
    }
}
