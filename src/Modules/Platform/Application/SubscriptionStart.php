<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

/** Gives a newly created account its first subscription, inside account creation's unit of work. */
interface SubscriptionStart
{
    public const DEFAULT_PLAN = 'starter';
    public const TRIAL_DAYS = 14;

    /** @return array{plan: string, status: string, trial_ends_at: string} */
    public function startTrial(): array;
}
