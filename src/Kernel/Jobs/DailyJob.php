<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

use RentalManager\Kernel\Time\LocalDate;

/**
 * Work done once per account per account-local day (PLAN T8.3). The scheduler resolves the job in a system scope
 * for one account and records the day once run() returns, so a failed run is retried on the next tick. Every job
 * must still be idempotent: running it twice for the same day creates nothing twice.
 */
interface DailyJob
{
    public function run(LocalDate $today): void;
}
