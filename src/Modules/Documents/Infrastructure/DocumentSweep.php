<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

use DateInterval;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Application\PurgeStaleDocuments;
use RentalManager\Modules\Documents\Infrastructure\CrossAccount\WpdbStaleDocumentAccounts;
use Throwable;

/**
 * Hourly Action Scheduler job that removes pending documents older than a day (DOMAIN §15). Each account runs in
 * its own explicit system context; one account's failure does not stop the others.
 */
final class DocumentSweep
{
    public const HOOK = 'rm_purge_stale_documents';
    private const GROUP = 'rental-manager';
    private const ACCOUNTS = 50;

    public function __construct(private readonly Container $root, private readonly SchemaGate $schema)
    {
    }

    public function register(): void
    {
        register_deactivation_hook(dirname(__DIR__, 4) . '/rental-manager.php', static function (): void {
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
            as_schedule_recurring_action(time() + 300, HOUR_IN_SECONDS, self::HOOK, [], self::GROUP, true);
        }
    }

    /** @return int documents removed */
    public function run(): int
    {
        if (!$this->schema->isReady()) {
            return 0;
        }
        /** @var Clock $clock */
        $clock = $this->root->get(Clock::class);
        /** @var WpdbStaleDocumentAccounts $stale */
        $stale = $this->root->get(WpdbStaleDocumentAccounts::class);
        $before = $clock->now()->sub(new DateInterval(PurgeStaleDocuments::AGE));
        $removed = 0;
        foreach ($stale->accounts($before, self::ACCOUNTS) as $account) {
            try {
                $scope = $this->root->scope(new AccountContext($account, null, null, 'system', 'job'));
                /** @var PurgeStaleDocuments $purge */
                $purge = $scope->get(PurgeStaleDocuments::class);
                $removed += $purge();
            } catch (Throwable $error) {
                // The next run retries; purging is idempotent.
                continue;
            }
        }
        return $removed;
    }
}
