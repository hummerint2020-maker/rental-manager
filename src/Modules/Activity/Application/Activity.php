<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Application;

use DateTimeZone;
use RentalManager\Modules\Activity\Domain\ActivityEntry;
use RentalManager\Modules\Activity\Domain\ActivityScope;

/** Reads one unit's, renter's or contract's timeline in the current account (PLAN T8.4). */
final class Activity
{
    public const SCOPES = ActivityScope::ALL;

    public function __construct(private readonly ActivityStore $store)
    {
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    public function timeline(string $scope, string $id, int $offset, int $limit): array
    {
        [$entries, $total] = $this->store->page($scope, $id, $offset, $limit);
        return [array_map(static fn (ActivityEntry $entry): array => [
            'id' => $entry->eventId,
            'type' => $entry->type,
            'data' => (object) $entry->data,
            'occurred_at' => $entry->occurredAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ], $entries), $total];
    }
}
