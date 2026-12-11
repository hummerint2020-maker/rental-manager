<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Outbox\DueEvents;

final class OutboxDispatcher
{
    public const HOOK = 'rm_dispatch_outbox';
    private const GROUP = 'rental-manager';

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
        add_action(self::HOOK, $this->dispatch(...));
        if (did_action('action_scheduler_init')) {
            $this->schedule();
        }
    }

    public function schedule(): void
    {
        if (!as_has_scheduled_action(self::HOOK, [], self::GROUP)) {
            as_schedule_recurring_action(time() + 60, 60, self::HOOK, [], self::GROUP, true);
        }
    }

    public function dispatch(): void
    {
        if (!$this->schema->isReady()) {
            return;
        }
        /** @var DueEvents $due */
        $due = $this->root->get(DueEvents::class);
        $runner = new JobRunner($this->root);
        foreach ($due->nextBatch() as $job) {
            $runner->run($job);
        }
    }
}
