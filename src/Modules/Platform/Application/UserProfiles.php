<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Modules\Platform\Domain\UserProfile;

/** Port: the WordPress user's display name and email. */
interface UserProfiles
{
    public function find(int $userId): ?UserProfile;
}
