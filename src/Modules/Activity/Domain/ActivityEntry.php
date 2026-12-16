<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Domain;

use DateTimeImmutable;

/** One line of a timeline: what happened, its display values, and when the event was recorded. */
final class ActivityEntry
{
    /** @param array<string, int|string|bool> $data */
    public function __construct(
        public readonly string $eventId,
        public readonly string $type,
        public readonly array $data,
        public readonly DateTimeImmutable $occurredAt
    ) {
    }
}
