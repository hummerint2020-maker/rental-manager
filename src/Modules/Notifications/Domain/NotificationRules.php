<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Domain;

/**
 * The in-app notifications of DOMAIN §19 that follow an outbox event. Reminders, expiring contracts and the overdue
 * digest come from the daily jobs as events of their own.
 */
final class NotificationRules
{
    /** @return array<string, NotificationRule> keyed by event name */
    public static function all(): array
    {
        $submission = static fn (
            string $type,
            string $audience,
            array $data = [],
            ?string $email = null
        ): NotificationRule => new NotificationRule(
            $type,
            'payment_submission',
            'submission_id',
            $audience,
            $data,
            $email
        );
        $updates = EmailKinds::PAYMENT_UPDATES;
        $maintenance = static fn (string $type, string $audience): NotificationRule
            => new NotificationRule($type, 'maintenance_request', 'request_id', $audience, ['title', 'status']);
        return [
            'submission.created' => $submission('submission_created', NotificationRule::STAFF, ['amount', 'currency']),
            'submission.resubmitted' => $submission('submission_resubmitted', NotificationRule::STAFF),
            'submission.approved' => $submission('submission_approved', NotificationRule::RENTER, [], $updates),
            'submission.rejected' => $submission(
                'submission_rejected',
                NotificationRule::RENTER,
                ['reason_code'],
                $updates
            ),
            'submission.clarification_requested' => $submission(
                'submission_clarification_requested',
                NotificationRule::RENTER,
                [],
                $updates
            ),
            'maintenance.created' => $maintenance('maintenance_created', NotificationRule::BOTH),
            'maintenance.updated' => $maintenance('maintenance_updated', NotificationRule::BOTH),
            'deposit.settled' => new NotificationRule(
                'deposit_settled',
                'deposit_settlement',
                'settlement_id',
                NotificationRule::RENTER,
                ['refund', 'shortfall', 'currency']
            ),
        ];
    }

    public static function for(string $event): ?NotificationRule
    {
        return self::all()[$event] ?? null;
    }
}
