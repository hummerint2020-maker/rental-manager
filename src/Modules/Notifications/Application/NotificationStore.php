<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Application;

use DateTimeImmutable;
use RentalManager\Modules\Notifications\Domain\Notification;

/** The current account's notifications and email choices; every call names the member it is for. */
interface NotificationStore
{
    /**
     * Adds a notification unless one with the same dedupe key exists; true when a row was added.
     *
     * @param array<string, int|string|bool|null> $data
     */
    public function add(
        int $userId,
        string $type,
        string $entityType,
        string $entityId,
        string $dedupeKey,
        array $data,
        DateTimeImmutable $now
    ): bool;

    /**
     * A page of the member's notifications, newest first, and the total count.
     *
     * @return array{0: list<Notification>, 1: int}
     */
    public function page(int $userId, bool $unreadOnly, int $offset, int $limit): array;

    public function unread(int $userId): int;

    public function find(int $userId, string $publicId): ?Notification;

    /** The member's notification with this dedupe key while it has not been emailed yet. */
    public function unsent(int $userId, string $dedupeKey): ?Notification;

    public function markEmailed(int $id, DateTimeImmutable $now): void;

    public function markRead(int $userId, int $id, DateTimeImmutable $now): void;

    /** @return int how many were marked */
    public function markAllRead(int $userId, DateTimeImmutable $now): int;

    /** @return array<string, bool> the member's saved email choices; missing kinds are on */
    public function emailChoices(int $userId): array;

    /** @param array<string, bool> $choices */
    public function saveEmailChoices(int $userId, array $choices, DateTimeImmutable $now): void;
}
