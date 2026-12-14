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

    /** The user's membership row in this account, whatever its status. */
    public function findByUser(int $userId): ?Membership;

    public function add(int $userId, string $role, ?int $renterId): MembershipKey;

    /** Turns a removed membership back on with a new role (re-invited users keep their row). */
    public function reactivate(Membership $membership, string $role, ?int $renterId, DateTimeImmutable $now): void;

    /** @return list<Membership> active memberships, oldest first */
    public function active(): array;

    public function changeRole(Membership $membership, string $role, DateTimeImmutable $now): void;

    /** Locks the active membership with this public id, if the account has one. */
    public function lockActive(string $publicId): ?Membership;

    /** Locks and counts the account's active owners. */
    public function lockActiveOwners(): int;

    /** The user id of the active membership that holds this renter record, if any. */
    public function activeUserForRenter(int $renterId): ?int;

    public function markRemoved(Membership $membership, DateTimeImmutable $now): void;
}
