<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Application;

use DateTimeImmutable;
use RentalManager\Modules\Activity\Domain\ActivityEntry;

interface ActivityStore
{
    /**
     * Adds one entry; the same event on the same timeline is kept once.
     *
     * @param array<string, int|string|bool> $data
     */
    public function add(
        string $eventId,
        string $scope,
        string $scopeId,
        string $type,
        array $data,
        DateTimeImmutable $occurredAt
    ): void;

    /** @return array{0: list<ActivityEntry>, 1: int} newest first, and the total */
    public function page(string $scope, string $scopeId, int $offset, int $limit): array;

    /** @param list<string> $eventIds removes every entry these events made */
    public function forget(array $eventIds): void;
}
