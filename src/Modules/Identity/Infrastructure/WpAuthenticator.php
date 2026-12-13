<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Modules\Identity\Application\Authenticator;
use WP_User;

final class WpAuthenticator implements Authenticator
{
    public function signIn(string $login, string $password, bool $remember): ?int
    {
        $user = wp_signon(['user_login' => $login, 'user_password' => $password, 'remember' => $remember], is_ssl());
        if (!$user instanceof WP_User) {
            return null;
        }
        wp_set_current_user($user->ID);
        return $user->ID;
    }

    public function restNonce(): string
    {
        return wp_create_nonce('wp_rest');
    }
}
