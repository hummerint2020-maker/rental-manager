<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;
use RentalManager\Modules\Identity\Domain\SupportGrant;

/** Port: the account's support grants (rm_support_grants). Every method is bound to the context's account. */
interface SupportGrantStore
{
    public function add(
        int $adminUserId,
        string $scope,
        int $hours,
        string $reason,
        DateTimeImmutable $now
    ): SupportGrant;

    /**
     * The grant locked for an update, or null when the account has no grant with this id.
     *
     * @phpstan-impure
     */
    public function lock(string $publicId): ?SupportGrant;

    /** @return list<SupportGrant> newest first */
    public function all(): array;

    public function approve(int $grantId, int $ownerId, DateTimeImmutable $now, DateTimeImmutable $expiresAt): void;

    public function reject(int $grantId, int $ownerId, DateTimeImmutable $now): void;

    public function revoke(int $grantId, int $userId, DateTimeImmutable $now): void;
}
