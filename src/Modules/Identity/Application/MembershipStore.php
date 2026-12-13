<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Modules\Identity\Domain\MembershipKey;

/** Port: memberships of the context's account. */
interface MembershipStore
{
    /** Any membership row, active or not, since (account_id, user_id) is unique. */
    public function isMember(int $userId): bool;

    public function add(int $userId, string $role, ?int $renterId): MembershipKey;
}
