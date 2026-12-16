<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Tenancy\AccountContext;
use Throwable;

/**
 * Runs the daily jobs (PLAN T8.3) from a recurring Action Scheduler action every 15 minutes. Each tick walks the
 * active accounts, works out each account's local day and runs, in a system scope of its own, every job that has
 * not run for that day yet. At most ACCOUNTS accounts do work per tick; the rest are picked up by the next ticks.
 * A job that throws is left unmarked and retried on the next tick; one account's failure never stops the others.
 */
final class DailyScheduler
{
    public const HOOK = 'rm_run_daily_jobs';
    private const GROUP = 'rental-manager';
    private const INTERVAL = 900;
    private const ACCOUNTS = 25;
    private const PAGE = 200;
    private const KEEP_DAYS = 14;

    public function __construct(private readonly Container $root, private readonly SchemaGate $schema)
    {
    }

    public function register(): void
    {
        register_deactivation_hook(dirname(__DIR__, 3) . '/rental-manager.php', static function (): void {
            as_unschedule_all_actions(self::HOOK, [], self::GROUP);
        });
        add_action('action_scheduler_init', $this->schedule(...));
        add_action('action_scheduler_ensure_recurring_actions', $this->schedule(...));
        add_action(self::HOOK, function (): void {
            $this->run();
        });
        if (did_action('action_scheduler_init')) {
            $this->schedule();
        }
    }

    public function schedule(): void
    {
        if (!as_has_scheduled_action(self::HOOK, [], self::GROUP)) {
            as_schedule_recurring_action(time() + 120, self::INTERVAL, self::HOOK, [], self::GROUP, true);
        }
    }

    /** @return int accounts that ran at least one job */
    public function run(): int
    {
        if (!$this->schema->isReady()) {
            return 0;
        }
        /** @var ActiveAccounts $accounts */
        $accounts = $this->root->get(ActiveAccounts::class);
        $worked = 0;
        $after = 0;
        while ($worked < self::ACCOUNTS) {
            $page = $accounts->after($after, self::PAGE);
            if ($page === []) {
                break;
            }
            foreach ($page as $account) {
                $after = $account;
                if ($worked >= self::ACCOUNTS) {
                    break;
                }
                try {
                    $worked += $this->runAccount($account) > 0 ? 1 : 0;
                } catch (Throwable) {
                    // The account's day stays unmarked, so the next tick tries again.
                    continue;
                }
            }
        }
        return $worked;
    }

    /** Runs the account's jobs that have not run for its local day; returns how many ran. */
    public function runAccount(int $account): int
    {
        $scope = $this->root->scope(new AccountContext($account, null, null, 'system', 'job'));
        /** @var AccountToday $calendar */
        $calendar = $scope->get(AccountToday::class);
        $today = $calendar->today();
        /** @var JobRuns $runs */
        $runs = $this->root->get(JobRuns::class);
        /** @var DailyJobRegistry $registry */
        $registry = $this->root->get(DailyJobRegistry::class);
        /** @var Clock $clock */
        $clock = $this->root->get(Clock::class);
        $done = array_flip($runs->done($account, $today));
        $ran = 0;
        foreach ($registry->all() as $key => $service) {
            if (isset($done[$key])) {
                continue;
            }
            try {
                $job = $scope->get($service);
                if (!$job instanceof DailyJob) {
                    throw new LogicException('Daily job must implement DailyJob: ' . $service);
                }
                $job->run($today);
                $runs->mark($account, $key, $today, $clock->now());
                $ran++;
            } catch (Throwable) {
                // Left unmarked: the next tick runs it again, which every job allows.
                continue;
            }
        }
        if ($ran > 0) {
            $runs->forget($account, $today->addDays(-self::KEEP_DAYS));
        }
        return $ran;
    }
}
