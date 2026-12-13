<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

use DateTimeImmutable;

/** A stored invitation as the use cases see it. */
final class Invitation
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $accountId,
        public readonly string $role,
        public readonly ?int $renterId,
        public readonly ?string $email,
        public readonly ?string $mobile,
        public readonly string $status,
        public readonly DateTimeImmutable $expiresAt,
        public readonly DateTimeImmutable $createdAt
    ) {
    }

    public function isUsable(DateTimeImmutable $now): bool
    {
        return $this->status === 'pending' && $now < $this->expiresAt;
    }
}
