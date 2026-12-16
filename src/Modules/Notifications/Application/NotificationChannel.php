<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Application;

use RentalManager\Modules\Notifications\Domain\EmailMessage;

/**
 * Sends one notification outside the app (PLAN T8.2). Called only from outbox and scheduled jobs, never while a
 * request waits. Throws when the message could not be handed over, so the job retries.
 */
interface NotificationChannel
{
    public function send(EmailMessage $message): void;
}
