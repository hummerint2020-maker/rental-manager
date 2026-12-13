<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/** One active membership of a user, as the account resolver needs it. */
final class ActiveMembership
{
    public function __construct(
        public readonly int $accountId,
        public readonly int $membershipId,
        public readonly string $publicId,
        public readonly string $role,
        public readonly ?int $renterId
    ) {
    }
}
