<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure\WordPress;

use WP_Error;
use WP_REST_Request;
use WP_User;

/**
 * Keeps app users out of WordPress itself (PLAN T2.5): no wp-admin, no admin bar, no core REST
 * user, media or comment endpoints, no author enumeration, no XML-RPC and no application passwords.
 * Site administrators (manage_options) keep full WordPress.
 */
final class Hardening
{
    public const RESTRICTED_REST = '#^/wp/v2/(users|media|comments)(/|$)#';

    public static function register(self $hardening): void
    {
        add_action('init', [ClientRole::class, 'ensure'], 1);
        add_action('admin_init', [$hardening, 'blockAdmin'], 1);
        add_filter('show_admin_bar', [$hardening, 'showAdminBar']);
        add_filter('rest_pre_dispatch', [$hardening, 'restrictCoreRest'], 10, 3);
        add_filter('request', [$hardening, 'blockAuthorQueries']);
        add_filter('wp_sitemaps_add_provider', [$hardening, 'sitemapProvider'], 10, 2);
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('xmlrpc_methods', [$hardening, 'xmlrpcMethods']);
        add_filter('wp_is_application_passwords_available_for_user', [$hardening, 'applicationPasswords'], 10, 2);
    }

    public function blockAdmin(): void
    {
        $target = $this->adminRedirect();
        if ($target !== null) {
            wp_safe_redirect($target);
            exit;
        }
    }

    /** Where a wp-admin request is sent instead, or null when it may go on. */
    public function adminRedirect(): ?string
    {
        if (!is_admin() || wp_doing_ajax() || !is_user_logged_in() || self::isAdministrator()) {
            return null;
        }
        if (($GLOBALS['pagenow'] ?? '') === 'admin-post.php') {
            return null;
        }
        return home_url('/app/');
    }

    public function showAdminBar(bool $show): bool
    {
        return $show && self::isAdministrator();
    }

    public function restrictCoreRest(mixed $result, mixed $server, mixed $request): mixed
    {
        if ($result !== null || !$request instanceof WP_REST_Request || self::isAdministrator()) {
            return $result;
        }
        if (preg_match(self::RESTRICTED_REST, $request->get_route()) !== 1) {
            return $result;
        }
        $status = is_user_logged_in() ? 403 : 401;
        return new WP_Error('rest_forbidden', __('Sorry, you are not allowed to do that.'), ['status' => $status]);
    }

    /**
     * @param array<string, mixed> $vars
     * @return array<string, mixed>
     */
    public function blockAuthorQueries(array $vars): array
    {
        if (self::isAdministrator() || (!isset($vars['author']) && !isset($vars['author_name']))) {
            return $vars;
        }
        unset($vars['author'], $vars['author_name']);
        $vars['error'] = '404';
        return $vars;
    }

    public function sitemapProvider(mixed $provider, string $name): mixed
    {
        return $name === 'users' ? false : $provider;
    }

    /**
     * @param array<string, mixed> $methods
     * @return array<string, mixed>
     */
    public function xmlrpcMethods(array $methods): array
    {
        return [];
    }

    public function applicationPasswords(bool $available, mixed $user): bool
    {
        return $available && !($user instanceof WP_User && ClientRole::holds($user));
    }

    private static function isAdministrator(): bool
    {
        return current_user_can('manage_options');
    }
}
