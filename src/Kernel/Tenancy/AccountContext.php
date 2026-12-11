<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Tenancy;

use InvalidArgumentException;

final class AccountContext
{
    public function __construct(
        public readonly int $accountId,
        public readonly ?int $userId,
        public readonly ?int $membershipId,
        public readonly string $role,
        public readonly string $actorType,
        public readonly ?int $renterId = null
    ) {
        foreach ([$accountId, $userId, $membershipId, $renterId] as $id) {
            if ($id !== null && $id <= 0) {
                throw new InvalidArgumentException('Context identities must be positive.');
            }
        }
        if ($role === '' || $actorType === '') {
            throw new InvalidArgumentException('Account context requires a role and an actor type.');
        }
    }
}
