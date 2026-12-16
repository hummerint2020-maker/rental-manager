<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use DateTimeImmutable;

/**
 * Reads the account's events still kept in the outbox, oldest first, so a projection such as the activity timeline
 * can be rebuilt from them (PLAN T8.4). Delivered events are kept for OutboxCleanup::KEEP_DAYS.
 */
interface OutboxHistory
{
    /**
     * @param list<string> $names
     * @return list<array{id: int, event_id: string, name: string, payload: array<string, mixed>,
     *     created_at: DateTimeImmutable}>
     */
    public function after(int $afterId, int $limit, array $names): array;

    /** When the event was recorded, or null once it is gone from the outbox. */
    public function recordedAt(string $eventId): ?DateTimeImmutable;
}
