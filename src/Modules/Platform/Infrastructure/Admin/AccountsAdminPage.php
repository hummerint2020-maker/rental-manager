<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure\Admin;

use InvalidArgumentException;
use RentalManager\Kernel\Container\Container;
use RentalManager\Modules\Platform\Infrastructure\AccountProvisioner;
use RentalManager\Modules\Platform\Infrastructure\ProvisionedAccount;
use Throwable;

/** System Admin page (manage_options) that creates an account with its owner. */
final class AccountsAdminPage
{
    public const ACTION = 'rm_create_account';
    public const SLUG = 'rental-manager-accounts';
    public const CLIENT_ROLE = 'rm_client';
    /** One box per action with its fields under their labels, on top of the WordPress admin styles. */
    private const STYLE = '.rm-admin .rm-box{margin-block:1rem;padding:0 1.25rem;background:#fff;'
        . 'border:1px solid #c3c4c7}'
        . '.rm-admin .rm-box summary{padding-block:1rem;font-size:14px;font-weight:600;cursor:pointer}'
        . '.rm-admin .rm-actions{display:grid;grid-template-columns:repeat(auto-fill,minmax(18rem,1fr));gap:1rem}'
        . '.rm-admin .rm-action{display:flex;flex-direction:column;gap:.75rem;align-items:flex-start;max-width:22rem;'
        . 'padding:1rem;background:#fff;border:1px solid #c3c4c7}'
        . '.rm-admin .rm-action h4{margin:0;font-size:14px}'
        . '.rm-admin .rm-action label{display:flex;flex-direction:column;gap:.25rem;width:100%}'
        . '.rm-admin .rm-action :is(input:not([type=submit]),select){width:100%;max-width:none}'
        . '.rm-admin .rm-action .button.delete{color:#b32d2e;border-color:#b32d2e}'
        . '.rm-admin td .rm-action{padding:0;border:0;background:none}'
        . '.rm-admin .search-box{float:none;display:flex;flex-wrap:wrap;gap:.5rem;margin-block:.75rem}';

    public function __construct(private readonly Container $root)
    {
    }

    public static function register(Container $root): void
    {
        $page = new self($root);
        add_action('admin_menu', [$page, 'menu'], 20);
        add_action('admin_post_' . self::ACTION, [$page, 'submit']);
        AccountAdminScreens::register($root);
    }

    public function menu(): void
    {
        add_submenu_page(
            'rental-manager',
            __('Accounts', 'rental-manager'),
            __('Accounts', 'rental-manager'),
            'manage_options',
            self::SLUG,
            [$this, 'render'],
            0
        );
        // WordPress repeats the parent as a first submenu item, a second link to System Health.
        remove_submenu_page('rental-manager', 'rental-manager');
    }

    public function render(): void
    {
        self::requireSystemAdmin();
        echo '<div class="wrap rm-admin"><h1>' . esc_html__('Accounts', 'rental-manager') . '</h1>';
        echo '<style>' . self::STYLE . '</style>';
        $screens = new AccountAdminScreens($this->root);
        $account = isset($_GET['account']) ? sanitize_text_field(wp_unslash((string) $_GET['account'])) : '';
        if ($account !== '') {
            $screens->renderDetail($account);
            echo '</div>';
            return;
        }
        $done = isset($_GET['rm_done']) ? sanitize_key(wp_unslash((string) $_GET['rm_done'])) : '';
        if ($done === 'settings') {
            echo '<div class="notice notice-success"><p>' . esc_html__('Saved.', 'rental-manager') . '</p></div>';
        }
        $created = isset($_GET['rm_created']) ? sanitize_text_field(wp_unslash((string) $_GET['rm_created'])) : '';
        $error = isset($_GET['rm_error']) ? sanitize_key(wp_unslash((string) $_GET['rm_error'])) : '';
        if ($created !== '') {
            echo '<div class="notice notice-success"><p>' . esc_html(sprintf(
                /* translators: %s: account public id */
                __('Account created: %s', 'rental-manager'),
                $created
            )) . '</p></div>';
        } elseif ($error !== '') {
            echo '<div class="notice notice-error"><p>' . esc_html(self::errorMessage($error)) . '</p></div>';
        }
        $screens->renderList();
        echo '<details class="rm-box"' . ($error !== '' ? ' open' : '') . '><summary>'
            . esc_html__('Create account', 'rental-manager') . '</summary>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        echo '<table class="form-table"><tbody>';
        self::field('rm_account_name', __('Account name', 'rental-manager'), 'text', true);
        self::field('rm_owner_email', __('Owner email', 'rental-manager'), 'email', true);
        self::field('rm_owner_name', __('Owner name (for a new user)', 'rental-manager'), 'text', false);
        echo '</tbody></table><p class="description">' . esc_html__(
            'An existing user with this email becomes the owner. Otherwise a new user is created and '
                . 'gets an email in Arabic with a link to set their password.',
            'rental-manager'
        ) . '</p>';
        submit_button(__('Create account', 'rental-manager'));
        echo '</form></details>';
        $screens->renderSettings();
        echo '</div>';
    }

    public function submit(): void
    {
        self::requireSystemAdmin();
        check_admin_referer(self::ACTION);
        $input = static fn (string $key): string => isset($_POST[$key])
            ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : '';
        $target = admin_url('admin.php?page=' . self::SLUG);
        try {
            $account = $this->create($input('rm_account_name'), $input('rm_owner_email'), $input('rm_owner_name'));
            $target = add_query_arg('rm_created', rawurlencode($account->publicId), $target);
        } catch (InvalidArgumentException $error) {
            $target = add_query_arg('rm_error', sanitize_key($error->getMessage()), $target);
        } catch (Throwable $error) {
            error_log('[rental-manager] account creation failed: ' . $error::class . ': ' . $error->getMessage());
            $target = add_query_arg('rm_error', 'failed', $target);
        }
        wp_safe_redirect($target);
        exit;
    }

    /** Creates the account for an existing user with this email, or for a new rm_client user. */
    public function create(string $name, string $email, string $ownerName): ProvisionedAccount
    {
        self::requireSystemAdmin();
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 190) {
            throw new InvalidArgumentException('invalid_name');
        }
        $email = sanitize_email($email);
        if ($email === '' || !is_email($email)) {
            throw new InvalidArgumentException('invalid_email');
        }
        $owner = get_user_by('email', $email);
        $ownerId = $owner !== false ? $owner->ID : $this->createOwner($email, $ownerName, $name);
        /** @var AccountProvisioner $provisioner */
        $provisioner = $this->root->get(AccountProvisioner::class);
        return $provisioner->create($name, $ownerId, get_current_user_id());
    }

    private function createOwner(string $email, string $displayName, string $accountName): int
    {
        if (get_role(self::CLIENT_ROLE) === null) {
            add_role(self::CLIENT_ROLE, 'Rental Manager client', ['read' => true]);
        }
        if (username_exists($email) !== false) {
            throw new InvalidArgumentException('user_create_failed');
        }
        $userId = wp_insert_user([
            'user_login' => $email,
            'user_email' => $email,
            'user_pass' => wp_generate_password(32),
            'display_name' => $displayName !== '' ? $displayName : $email,
            'role' => self::CLIENT_ROLE,
        ]);
        if (!is_int($userId)) {
            throw new InvalidArgumentException('user_create_failed');
        }
        $this->invite($userId, $email, $accountName);
        return $userId;
    }

    /**
     * Welcomes the new owner in Arabic with the link that sets their password. A mail that cannot be sent does not
     * undo the account: the owner can still ask for a sign-in code or a new link.
     */
    private function invite(int $userId, string $email, string $accountName): void
    {
        $user = get_userdata($userId);
        $key = $user === false ? '' : get_password_reset_key($user);
        if ($user === false || !is_string($key)) {
            error_log('[rental-manager] no password link for a new owner.');
            return;
        }
        $link = add_query_arg(
            ['action' => 'rp', 'key' => $key, 'login' => rawurlencode($user->user_login), 'wp_lang' => 'ar'],
            network_site_url('wp-login.php', 'login')
        );
        if (!OwnerWelcomeMail::send($email, $accountName, $link)) {
            error_log('[rental-manager] the welcome email for a new owner was not sent.');
        }
    }

    private static function requireSystemAdmin(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage accounts.', 'rental-manager'), '', ['response' => 403]);
        }
    }

    private static function errorMessage(string $code): string
    {
        return match ($code) {
            'invalid_name' => __('Enter an account name of up to 190 characters.', 'rental-manager'),
            'invalid_email' => __('Enter a valid owner email address.', 'rental-manager'),
            'user_create_failed' => __('The owner user could not be created.', 'rental-manager'),
            default => __('The account could not be created. Nothing was saved; please try again.', 'rental-manager'),
        };
    }

    private static function field(string $name, string $label, string $type, bool $required): void
    {
        echo '<tr><th scope="row"><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label></th><td>';
        echo '<input class="regular-text" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" type="'
            . esc_attr($type) . '"' . ($required ? ' required' : '') . '></td></tr>';
    }
}
