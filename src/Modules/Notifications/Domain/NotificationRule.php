<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Domain;

/**
 * What one outbox event becomes: a notification type about an entity, for the account's staff, for the renter the
 * event names, or both. dataKeys are the payload values kept for display. emailKind, when set, also sends the
 * notification by email to members who have not turned that kind off (DOMAIN §19).
 */
final class NotificationRule
{
    public const STAFF = 'staff';
    public const RENTER = 'renter';
    public const BOTH = 'both';

    /** @param list<string> $dataKeys */
    public function __construct(
        public readonly string $type,
        public readonly string $entityType,
        public readonly string $entityKey,
        public readonly string $audience,
        public readonly array $dataKeys = [],
        public readonly ?string $emailKind = null
    ) {
    }

    public function reachesStaff(): bool
    {
        return $this->audience !== self::RENTER;
    }

    public function reachesRenter(): bool
    {
        return $this->audience !== self::STAFF;
    }
}
