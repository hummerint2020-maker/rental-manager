<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Infrastructure;

use RentalManager\Modules\Notifications\Application\NotificationChannel;
use RentalManager\Modules\Notifications\Domain\EmailMessage;
use RuntimeException;

/**
 * Sends through wp_mail, so the site's own mail setup (an SMTP plugin or the host's mailer) delivers it. The body
 * is a small right-to-left (or left-to-right) HTML page with the same text as plain paragraphs.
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
        $dir = $message->locale === 'ar' ? 'rtl' : 'ltr';
        $body = '';
        foreach ($message->paragraphs as $paragraph) {
            $body .= '<p style="margin:0 0 16px">' . esc_html($paragraph) . '</p>';
        }
        if ($message->appPath !== null) {
            $url = home_url('/app/' . ltrim($message->appPath, '/'));
            $body .= '<p style="margin:24px 0"><a href="' . esc_url($url) . '" style="background:#0f766e;color:#fff;'
                . 'padding:10px 18px;border-radius:6px;text-decoration:none">'
                . esc_html($message->buttonLabel ?? $url) . '</a></p>';
        }
        return '<!DOCTYPE html><html lang="' . esc_attr($message->locale) . '" dir="' . $dir . '"><head>'
            . '<meta charset="UTF-8"><title>' . esc_html($message->subject) . '</title></head>'
            . '<body style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.6;color:#0f172a;'
            . 'text-align:' . ($dir === 'rtl' ? 'right' : 'left') . '">' . $body . '</body></html>';
    }
}
