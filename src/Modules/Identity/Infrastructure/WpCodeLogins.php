<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Modules\Identity\Application\CodeLogins;
use RentalManager\Modules\Identity\Application\LoginIdentifiers;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;
use WP_Session_Tokens;
use WP_User;

/** The same logins a password sign-in accepts: the plugin's identifiers first, then the WordPress email. */
final class WpCodeLogins implements CodeLogins
{
    public function __construct(private readonly LoginIdentifiers $identifiers)
    {
    }

    public function find(string $type, string $value): ?array
    {
        $userId = $this->identifiers->userFor($value);
        if ($userId === null && $type === LoginIdentifier::EMAIL) {
            $user = get_user_by('email', $value);
            $userId = $user instanceof WP_User ? $user->ID : null;
        }
        $user = $userId === null ? false : get_userdata($userId);
        if (!$user instanceof WP_User) {
            return null;
        }
        $email = $type === LoginIdentifier::EMAIL ? $value : null;
        return ['user_id' => $user->ID, 'email' => $email];
    }

    public function changePassword(int $userId, string $password): void
    {
        wp_set_password($password, $userId);
        WP_Session_Tokens::get_instance($userId)->destroy_all();
    }

    public function signIn(int $userId, bool $remember): void
    {
        // As in WpAuthenticator: the REST nonce returned now must be tied to the new session cookie.
        $capture = static function (string $cookie): void {
            $_COOKIE[LOGGED_IN_COOKIE] = $cookie;
        };
        add_action('set_logged_in_cookie', $capture);
        try {
            wp_set_auth_cookie($userId, $remember, is_ssl());
        } finally {
            remove_action('set_logged_in_cookie', $capture);
        }
        wp_set_current_user($userId);
        $user = get_userdata($userId);
        if ($user instanceof WP_User) {
            do_action('wp_login', $user->user_login, $user);
        }
    }
}
