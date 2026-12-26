<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Domain;

/**
 * The text of each notification email (PLAN T8.2), in Arabic, or in English for accounts set to English. Emails
 * say what happened and link to the app; they carry no amounts or notes, so nothing private sits in a mailbox. The
 * owner's overdue digest gives only how many rent payments became overdue that day.
 */
final class EmailTemplates
{
    private const TEXT = [
        'ar' => [
            'submission_approved' => [
                'تمت الموافقة على إبلاغ الدفع',
                'تمت مراجعة إبلاغ الدفع الذي أرسلته والموافقة عليه، وصدر لك إيصال يمكنك تنزيله من التطبيق.',
            ],
            'submission_rejected' => [
                'تم رفض إبلاغ الدفع',
                'لم يُقبل إبلاغ الدفع الذي أرسلته، ولم يُسجَّل المبلغ في حسابك. راجع السبب ثم أرسله من جديد.',
            ],
            'submission_clarification_requested' => [
                'مطلوب توضيح لإبلاغ الدفع',
                'هناك سؤال عن إبلاغ الدفع الذي أرسلته. يمكنك تعديله وإرساله مرة أخرى.',
            ],
            'rent_overdue_digest' => [
                'دفعات إيجار متأخرة',
                'عدد دفعات الإيجار التي أصبحت متأخرة اليوم: %d. ستجد المتأخرين وما على كل منهم في الصفحة الرئيسية.',
            ],
            'reason' => 'السبب: ',
            'open' => 'افتح التطبيق',
            'footer' => 'وصلتك هذه الرسالة من مدير الإيجارات. يمكنك إيقافها من صفحة الإشعارات.',
        ],
        'en' => [
            'submission_approved' => [
                'Your payment report was approved',
                'The payment report you sent was approved. Your receipt is ready to download in the app.',
            ],
            'submission_rejected' => [
                'Your payment report was rejected',
                'The payment report you sent was not accepted, and nothing was added to your account. Check the '
                    . 'reason, then send it again.',
            ],
            'submission_clarification_requested' => [
                'A question about your payment report',
                'There is a question about the payment report you sent. You can change it and send it again.',
            ],
            'rent_overdue_digest' => [
                'Rent payments are overdue',
                'Rent payments that became overdue today: %d. The Home page shows who is late and what each owes.',
            ],
            'reason' => 'Reason: ',
            'open' => 'Open the app',
            'footer' => 'You got this email from Rental Manager. You can turn it off on the Notifications page.',
        ],
    ];

    private const REASONS = [
        'ar' => [
            'amount_mismatch' => 'المبلغ لا يطابق ما تم استلامه',
            'not_received' => 'لم يصل المبلغ',
            'invalid_proof' => 'الإثبات غير صالح',
            'wrong_period' => 'الفترة غير صحيحة',
            'duplicate' => 'إبلاغ مكرر',
            'other' => 'سبب آخر',
        ],
        'en' => [
            'amount_mismatch' => 'The amount does not match what was received',
            'not_received' => 'The money was not received',
            'invalid_proof' => 'The proof is not valid',
            'wrong_period' => 'The period is wrong',
            'duplicate' => 'A duplicate report',
            'other' => 'Another reason',
        ],
    ];

    /** The email for this notification, or null when its type has no email. */
    public static function render(
        Notification $notification,
        string $to,
        string $locale,
        string $sender = ''
    ): ?EmailMessage {
        $locale = $locale === 'en' ? 'en' : 'ar';
        $text = self::TEXT[$locale];
        $lines = $text[$notification->type] ?? null;
        if (!is_array($lines)) {
            return null;
        }
        [$subject, $body] = $lines;
        $count = $notification->data['count'] ?? 0;
        $paragraphs = [sprintf($body, is_int($count) ? $count : 0)];
        $reason = $notification->data['reason_code'] ?? null;
        if (is_string($reason) && isset(self::REASONS[$locale][$reason])) {
            $paragraphs[] = $text['reason'] . self::REASONS[$locale][$reason];
        }
        return new EmailMessage(
            $to,
            $locale,
            $subject,
            $paragraphs,
            self::path($notification),
            $text['open'],
            $sender,
            $text['footer']
        );
    }

    private static function path(Notification $notification): ?string
    {
        return match ($notification->entityType) {
            'payment_submission' => 'payments/' . rawurlencode($notification->entityId),
            'overdue_digest' => '',
            default => null,
        };
    }
}
