<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Tenancy;

use InvalidArgumentException;

final class AccountContext
{
    /** A support grant's scope (DOMAIN §17): read_only never writes or opens sensitive data. */
    public const SUPPORT_SCOPES = ['read_only', 'read_write'];

    public function __construct(
        public readonly int $accountId,
        public readonly ?int $userId,
        public readonly ?int $membershipId,
        public readonly string $role,
        public readonly string $actorType,
        public readonly ?int $renterId = null,
        public readonly ?string $supportScope = null
    ) {
        foreach ([$accountId, $userId, $membershipId, $renterId] as $id) {
            if ($id !== null && $id <= 0) {
                throw new InvalidArgumentException('Context identities must be positive.');
            }
        }
        if ($role === '' || $actorType === '') {
            throw new InvalidArgumentException('Account context requires a role and an actor type.');
        }
        if (($actorType === 'support') !== in_array($supportScope, self::SUPPORT_SCOPES, true)) {
            throw new InvalidArgumentException('A support context needs a support scope, and only it has one.');
        }
    }

    public function readOnlySupport(): bool
    {
        return $this->supportScope === 'read_only';
    }
}
