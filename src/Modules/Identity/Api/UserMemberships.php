<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/** Cross-account read of one signed-in user's own memberships, used only to resolve which account a request uses. */
interface UserMemberships
{
    /** @return list<ActiveMembership> ordered by account id */
    public function active(int $userId): array;
}
