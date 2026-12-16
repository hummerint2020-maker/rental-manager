<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Application;

use RentalManager\Kernel\Outbox\OutboxHistory;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Modules\Activity\Domain\ActivityRules;

/**
 * Rebuilds the account's timelines from the events still kept in the outbox (`wp rm activity:rebuild`, PLAN T8.4).
 * Each kept event's entries are removed and projected again; entries of events the outbox no longer keeps stay as
 * they are, since nothing is left to rebuild them from.
 */
final class ActivityRebuild
{
    private const BATCH = 500;

    public function __construct(
        private readonly OutboxHistory $history,
        private readonly ActivityStore $store,
        private readonly ActivityProjector $projector,
        private readonly UnitOfWork $work
    ) {
    }

    /** @return int how many events were replayed */
    public function run(): int
    {
        $names = array_keys(ActivityRules::all());
        $after = 0;
        $replayed = 0;
        do {
            $events = $this->history->after($after, self::BATCH, $names);
            if ($events === []) {
                break;
            }
            $this->work->run(function () use ($events): void {
                $this->store->forget(array_column($events, 'event_id'));
                foreach ($events as $event) {
                    $this->projector->project(
                        $event['event_id'],
                        $event['name'],
                        $event['payload'],
                        $event['created_at']
                    );
                }
            });
            $after = $events[count($events) - 1]['id'];
            $replayed += count($events);
        } while (count($events) === self::BATCH);
        return $replayed;
    }
}
