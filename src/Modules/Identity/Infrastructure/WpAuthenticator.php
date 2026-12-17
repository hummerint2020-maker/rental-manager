<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Errors\RateLimited;
use RentalManager\Modules\Identity\Application\Authenticator;
use WP_Error;
use WP_User;

final class WpAuthenticator implements Authenticator
{
    public function signIn(string $login, string $password, bool $remember): ?int
    {
        // The REST nonce returned with the sign-in must be tied to the new session, whose cookie the browser
        // only sends from the next request on; expose it to wp_get_session_token() for this request.
        $capture = static function (string $cookie): void {
            $_COOKIE[LOGGED_IN_COOKIE] = $cookie;
        };
        add_action('set_logged_in_cookie', $capture);
        try {
            $user = wp_signon(
                ['user_login' => $login, 'user_password' => $password, 'remember' => $remember],
                is_ssl()
            );
        } finally {
            remove_action('set_logged_in_cookie', $capture);
        }
        if ($user instanceof WP_Error && $user->get_error_code() === LoginThrottle::LOCKED) {
            $data = $user->get_error_data();
            throw new RateLimited(max(1, (int) (is_array($data) ? ($data['retry_after'] ?? 1) : 1)));
        }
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

    public function signOut(): void
    {
        if (is_user_logged_in()) {
            wp_logout();
        }
    }

    /** admin-ajax answer for the app's nonce refresh after rest_cookie_invalid_nonce. */
    public static function registerNonceRefresh(): void
    {
        add_action('wp_ajax_rm_rest_nonce', static function (): void {
            nocache_headers();
            wp_send_json_success(['nonce' => wp_create_nonce('wp_rest')]);
        });
        add_action('wp_ajax_nopriv_rm_rest_nonce', static function (): void {
            nocache_headers();
            wp_send_json_error(['code' => 'authentication_required'], 401);
        });
    }
}
