<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;
use RentalManager\Modules\Identity\Domain\Membership;
use RentalManager\Modules\Identity\Domain\MembershipKey;

/** Port: memberships of the context's account. */
interface MembershipStore
{
    /** Any membership row, active or not, since (account_id, user_id) is unique. */
    public function isMember(int $userId): bool;

    public function add(int $userId, string $role, ?int $renterId): MembershipKey;

    /** Locks the active membership with this public id, if the account has one. */
    public function lockActive(string $publicId): ?Membership;

    /** Locks and counts the account's active owners. */
    public function lockActiveOwners(): int;

    public function markRemoved(Membership $membership, DateTimeImmutable $now): void;
}
