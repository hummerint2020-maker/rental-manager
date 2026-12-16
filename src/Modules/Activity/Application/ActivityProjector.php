<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Outbox\EventListener;
use RentalManager\Kernel\Outbox\OutboxHistory;
use RentalManager\Modules\Activity\Domain\ActivityRules;

/**
 * Projects outbox events into the unit, renter and contract timelines (PLAN T8.4, DOMAIN §18). An entry is dated
 * when its event was recorded, so a rebuild gives the same timeline; the unique (event, timeline) key makes a retried
 * delivery add nothing.
 */
final class ActivityProjector implements EventListener
{
    public function __construct(
        private readonly ActivityStore $store,
        private readonly OutboxHistory $history,
        private readonly Clock $clock
    ) {
    }

    public function handle(string $eventId, string $name, array $payload): void
    {
        $this->project($eventId, $name, $payload, $this->history->recordedAt($eventId) ?? $this->clock->now());
    }

    /** @param array<string, mixed> $payload */
    public function project(string $eventId, string $name, array $payload, DateTimeImmutable $at): void
    {
        $rule = ActivityRules::for($name);
        if ($rule === null) {
            return;
        }
        $data = [];
        foreach ($rule['data'] as $key) {
            $value = $payload[$key] ?? null;
            if (is_int($value) || is_bool($value) || (is_string($value) && mb_strlen($value) <= 190)) {
                $data[$key] = $value;
            }
        }
        foreach (ActivityRules::scopes($payload) as [$scope, $id]) {
            $this->store->add($eventId, $scope, $id, $rule['type'], $data, $at);
        }
    }
}
