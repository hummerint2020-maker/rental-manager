<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Infrastructure;

use RentalManager\Modules\Billing\Application\PasswordCheck;
use WP_User;

/** Checks the password against the WordPress login with `wp_check_password`. */
final class WpPasswordCheck implements PasswordCheck
{
    public function matches(int $userId, string $password): bool
    {
        $user = get_userdata($userId);
        return $user instanceof WP_User && $password !== ''
            && wp_check_password($password, $user->user_pass, $user->ID);
    }
}
