<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/**
 * Cross-account read of one user's live support grants (approved and not yet expired or revoked), used only to
 * resolve which account a request uses. An expired or revoked grant is simply not returned.
 */
interface SupportSessions
{
    public function active(int $userId, int $accountId): ?ActiveSupport;

    /** @return list<ActiveSupport> ordered by account id */
    public function forUser(int $userId): array;
}
