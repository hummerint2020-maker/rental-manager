<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Application\StaffNames;

final class WpStaffNames implements StaffNames
{
    public function name(int $userId): ?string
    {
        $user = $userId > 0 ? get_userdata($userId) : false;
        if ($user === false) {
            return null;
        }
        $name = trim((string) $user->display_name);
        return $name === '' ? null : $name;
    }
}
