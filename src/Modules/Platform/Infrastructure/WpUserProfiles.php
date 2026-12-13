<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use RentalManager\Modules\Platform\Application\UserProfiles;
use RentalManager\Modules\Platform\Domain\UserProfile;

final class WpUserProfiles implements UserProfiles
{
    public function find(int $userId): ?UserProfile
    {
        $user = get_userdata($userId);
        if ($user === false) {
            return null;
        }
        return new UserProfile((string) $user->display_name, (string) $user->user_email);
    }
}
