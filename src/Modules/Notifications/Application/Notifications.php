<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Application;

use DateTimeInterface;
use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Notifications\Domain\EmailKinds;
use RentalManager\Modules\Notifications\Domain\Notification;

/**
 * The signed-in member's own notifications in the current account: the bell count, the list, marking read and the
 * email choices. Another member's or another account's notification is not found.
 */
final class Notifications
{
    public const UNREAD = 'unread';

    public function __construct(
        private readonly NotificationStore $store,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    public function list(bool $unreadOnly, int $offset, int $limit): array
    {
        [$items, $total] = $this->store->page($this->user(), $unreadOnly, $offset, $limit);
        return [array_map(self::view(...), $items), $total];
    }

    /** @return array{count: int} */
    public function unread(): array
    {
        return ['count' => $this->store->unread($this->user())];
    }

    /** @return array<string, mixed> */
    public function read(string $publicId): array
    {
        $user = $this->user();
        $notification = $this->store->find($user, $publicId)
            ?? throw new NotFound('not_found', 'Notification not found.');
        if ($notification->readAt === null) {
            $this->store->markRead($user, $notification->id, $this->clock->now());
            $notification = $this->store->find($user, $publicId) ?? $notification;
        }
        return self::view($notification);
    }

    /** @return array{marked: int} */
    public function readAll(): array
    {
        return ['marked' => $this->store->markAllRead($this->user(), $this->clock->now())];
    }

    /** @return array{email: array<string, bool>} */
    public function preferences(): array
    {
        $saved = $this->store->emailChoices($this->user());
        $email = [];
        foreach (EmailKinds::forRole($this->context->role) as $kind) {
            $email[$kind] = $saved[$kind] ?? true;
        }
        return ['email' => $email];
    }

    /**
     * @param array<string, bool> $email choices for kinds of the member's role
     * @return array{email: array<string, bool>}
     */
    public function savePreferences(array $email): array
    {
        $choices = $this->store->emailChoices($this->user());
        foreach (EmailKinds::forRole($this->context->role) as $kind) {
            if (array_key_exists($kind, $email)) {
                $choices[$kind] = $email[$kind];
            }
        }
        $this->store->saveEmailChoices($this->user(), $choices, $this->clock->now());
        return $this->preferences();
    }

    /** @return list<string> */
    public function emailKinds(): array
    {
        return EmailKinds::forRole($this->context->role);
    }

    private function user(): int
    {
        return $this->context->userId ?? throw new LogicException('Notifications need a signed-in member.');
    }

    /** @return array<string, mixed> */
    private static function view(Notification $notification): array
    {
        return [
            'id' => $notification->publicId,
            'type' => $notification->type,
            'entity' => ['type' => $notification->entityType, 'id' => $notification->entityId],
            'data' => (object) $notification->data,
            'read_at' => $notification->readAt?->format(DateTimeInterface::ATOM),
            'created_at' => $notification->createdAt->format(DateTimeInterface::ATOM),
        ];
    }
}
