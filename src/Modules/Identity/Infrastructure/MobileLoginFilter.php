<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Modules\Identity\Application\LoginIdentifiers;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;
use WP_Error;
use WP_User;

/**
 * Lets WordPress sign-in (wp-login.php and the plugin's login endpoint) accept a mobile number:
 * the number is mapped to its user before core checks the password. Emails are left to core.
 */
final class MobileLoginFilter
{
    public function __construct(private readonly LoginIdentifiers $identifiers)
    {
    }

    public static function register(self $filter): void
    {
        add_filter('authenticate', [$filter, 'authenticate'], 15, 3);
    }

    public function authenticate(mixed $user, mixed $login, mixed $password): mixed
    {
        if ($user instanceof WP_User || !is_string($login) || !is_string($password) || str_contains($login, '@')) {
            return $user;
        }
        $mobile = LoginIdentifier::mobile($login);
        $userId = $mobile === null ? null : $this->identifiers->userFor($mobile);
        if ($userId === null) {
            return $user;
        }
        $wpUser = get_userdata($userId);
        if ($wpUser === false) {
            return $user;
        }
        $result = wp_authenticate_username_password(null, $wpUser->user_login, $password);
        return $result instanceof WP_User ? $result : new WP_Error('invalid_credentials', '');
    }
}
