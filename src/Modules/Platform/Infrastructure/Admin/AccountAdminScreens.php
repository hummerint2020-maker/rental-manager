<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure\Admin;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\SupportRequests;
use RentalManager\Modules\Platform\Application\AccountAdminStore;
use RentalManager\Modules\Platform\Application\AccountDetail;
use RentalManager\Modules\Platform\Application\ManageAccount;
use RentalManager\Modules\Platform\Domain\EntitlementResolver;
use RentalManager\Modules\Platform\Infrastructure\PlatformSettings;
use Throwable;

/**
 * The System Admin's account screens (PLAN T9.3): the account list with filters, one account's plan, access, usage,
 * overrides and audit, the actions on it, and the platform settings. Every action needs a reason and is audited;
 * the admin acts in the account's scope as a `system_admin` actor.
 */
final class AccountAdminScreens
{
    public const ACTION = 'rm_account_admin';
    public const SETTINGS_ACTION = 'rm_platform_settings';
    public const PER_PAGE = 20;
    public const OPERATIONS = [
        'extend', 'change_plan', 'suspend', 'reactivate', 'grant_override', 'revoke_override', 'request_support',
    ];

    public function __construct(private readonly Container $root)
    {
    }

    public static function register(Container $root): void
    {
        $screens = new self($root);
        add_action('admin_post_' . self::ACTION, [$screens, 'submit']);
        add_action('admin_post_' . self::SETTINGS_ACTION, [$screens, 'submitSettings']);
    }

    /**
     * Applies one admin action to the account. Throws ValidationFailed for bad input and NotFound for an unknown
     * account or override.
     *
     * @param array<string, string> $input
     */
    public function apply(string $publicId, string $operation, array $input): void
    {
        self::requireSystemAdmin();
        $scope = $this->scope($publicId);
        $reason = $input['reason'] ?? '';
        if ($operation === 'request_support') {
            $support = $scope->get(SupportRequests::class);
            \assert($support instanceof SupportRequests);
            $support->request($input['scope'] ?? '', (int) ($input['hours'] ?? '0'), $reason);
            return;
        }
        $manage = $scope->get(ManageAccount::class);
        \assert($manage instanceof ManageAccount);
        match ($operation) {
            'extend' => $manage->extend($input['until'] ?? '', $reason),
            'change_plan' => $manage->changePlan($input['plan'] ?? '', $reason),
            'suspend' => $manage->suspend($reason),
            'reactivate' => $manage->reactivate($reason),
            'grant_override' => $manage->grantOverride(
                $input['key'] ?? '',
                $input['value'] ?? '',
                $input['expires_at'] ?? '',
                $reason
            ),
            'revoke_override' => $manage->revokeOverride((int) ($input['override'] ?? '0'), $reason),
            default => throw ValidationFailed::fields(['operation' => 'unknown']),
        };
    }

    /** @return array<string, mixed> */
    public function detail(string $publicId): array
    {
        self::requireSystemAdmin();
        $detail = $this->scope($publicId)->get(AccountDetail::class);
        \assert($detail instanceof AccountDetail);
        return $detail();
    }

    /**
     * @param array{q?: string, admin_status?: string, plan?: string, status?: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function accounts(array $filters, int $page): array
    {
        self::requireSystemAdmin();
        $result = $this->store()->search($filters, max(1, $page), self::PER_PAGE);
        $standing = $this->root->get(AccountStanding::class);
        \assert($standing instanceof AccountStanding);
        $rows = [];
        foreach ($result['rows'] as $row) {
            $rows[] = $row + ['mode' => $standing->of($row['id'])['mode']];
        }
        return ['rows' => $rows, 'total' => $result['total']];
    }

    public function submit(): void
    {
        self::requireSystemAdmin();
        $publicId = self::posted('account');
        check_admin_referer(self::ACTION . '_' . $publicId);
        $operation = self::posted('operation');
        $input = [];
        foreach (['reason', 'until', 'plan', 'key', 'value', 'expires_at', 'override', 'scope', 'hours'] as $field) {
            $input[$field] = self::posted($field, $field === 'reason');
        }
        $target = add_query_arg(
            ['page' => AccountsAdminPage::SLUG, 'account' => rawurlencode($publicId)],
            admin_url('admin.php')
        );
        try {
            $this->apply($publicId, $operation, $input);
            $target = add_query_arg('rm_done', sanitize_key($operation), $target);
        } catch (ValidationFailed $error) {
            /** @var array<string, string> $fields */
            $fields = $error->details()['fields'] ?? [];
            $target = add_query_arg('rm_invalid', rawurlencode(implode(',', array_keys($fields))), $target);
        } catch (NotFound) {
            $target = add_query_arg('rm_error', 'not_found', $target);
        } catch (Throwable $error) {
            error_log('[rental-manager] account admin action failed: ' . $error::class . ': ' . $error->getMessage());
            $target = add_query_arg('rm_error', 'failed', $target);
        }
        wp_safe_redirect($target);
        exit;
    }

    public function submitSettings(): void
    {
        self::requireSystemAdmin();
        check_admin_referer(self::SETTINGS_ACTION);
        $messages = [];
        foreach (PlatformSettings::MESSAGES as $kind) {
            $messages[$kind] = self::posted('message_' . $kind, true);
        }
        $this->settings()->save((int) self::posted('grace_days'), $messages);
        wp_safe_redirect(add_query_arg(
            ['page' => AccountsAdminPage::SLUG, 'rm_done' => 'settings'],
            admin_url('admin.php')
        ));
        exit;
    }

    public function renderList(): void
    {
        $filters = [];
        foreach (['q', 'admin_status', 'plan', 'status'] as $key) {
            $filters[$key] = isset($_GET[$key]) ? sanitize_text_field(wp_unslash((string) $_GET[$key])) : '';
        }
        $page = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
        $result = $this->accounts($filters, $page);
        echo '<h2>' . esc_html__('All accounts', 'rental-manager') . '</h2>';
        echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr(AccountsAdminPage::SLUG) . '">';
        echo '<p class="search-box"><input type="search" name="q" value="' . esc_attr($filters['q']) . '" placeholder="'
            . esc_attr__('Name or account id', 'rental-manager') . '"> ';
        $statuses = AccountAdminStore::ADMIN_STATUSES;
        $any = __('Any account status', 'rental-manager');
        self::select('admin_status', $statuses, $filters['admin_status'], self::adminStatusLabels(), $any);
        $plans = [];
        foreach ($this->store()->plans() as $plan) {
            $plans[$plan['code']] = $plan['name'];
        }
        self::select('plan', array_keys($plans), $filters['plan'], $plans, __('Any plan', 'rental-manager'));
        $any = __('Any subscription', 'rental-manager');
        self::select('status', AccountAdminStore::STATUSES, $filters['status'], self::statusLabels(), $any);
        submit_button(__('Filter', 'rental-manager'), 'secondary', '', false);
        echo '</p></form>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach (
            [
            __('Account', 'rental-manager'), __('Account id', 'rental-manager'), __('Plan', 'rental-manager'),
            __('Subscription', 'rental-manager'), __('Ends', 'rental-manager'), __('Account status', 'rental-manager'),
            __('Access', 'rental-manager'),
            ] as $heading
        ) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        if ($result['rows'] === []) {
            echo '<tr><td colspan="7">' . esc_html__('No accounts match.', 'rental-manager') . '</td></tr>';
        }
        foreach ($result['rows'] as $row) {
            $link = add_query_arg(
                ['page' => AccountsAdminPage::SLUG, 'account' => rawurlencode((string) $row['public_id'])],
                admin_url('admin.php')
            );
            echo '<tr><td><a href="' . esc_url($link) . '">' . esc_html((string) $row['name']) . '</a></td>';
            echo '<td><code>' . esc_html((string) $row['public_id']) . '</code></td>';
            echo '<td>' . esc_html((string) ($row['plan_name'] ?? '—')) . '</td>';
            echo '<td>' . esc_html(self::statusLabels()[(string) ($row['status'] ?? '')] ?? '—') . '</td>';
            echo '<td>' . esc_html(self::endsAt($row)) . '</td>';
            echo '<td>' . esc_html(self::adminStatusLabels()[(string) $row['admin_status']] ?? '') . '</td>';
            echo '<td>' . esc_html(self::modeLabels()[(string) $row['mode']] ?? '') . '</td></tr>';
        }
        echo '</tbody></table>';
        $pages = (int) ceil($result['total'] / self::PER_PAGE);
        if ($pages > 1) {
            $links = paginate_links([
                'base' => add_query_arg('paged', '%#%'),
                'format' => '',
                'current' => $page,
                'total' => $pages,
            ]);
            echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post((string) $links) . '</div></div>';
        }
    }

    public function renderSettings(): void
    {
        $settings = $this->settings()->all();
        echo '<details class="rm-box"><summary>' . esc_html__('Platform settings', 'rental-manager') . '</summary>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::SETTINGS_ACTION) . '">';
        wp_nonce_field(self::SETTINGS_ACTION);
        echo '<table class="form-table"><tbody><tr><th scope="row"><label for="rm_grace_days">'
            . esc_html__('Grace days after a paid period ends', 'rental-manager') . '</label></th><td>'
            . '<input id="rm_grace_days" name="grace_days" type="number" min="0" max="'
            . esc_attr((string) PlatformSettings::MAX_GRACE_DAYS) . '" value="'
            . esc_attr((string) $settings['grace_days']) . '"></td></tr>';
        $labels = [
            'trial' => __('Message during a trial', 'rental-manager'),
            'past_due' => __('Message during the grace period', 'rental-manager'),
            'read_only' => __('Message in read-only mode', 'rental-manager'),
            'blocked' => __('Message for a suspended account', 'rental-manager'),
        ];
        foreach (PlatformSettings::MESSAGES as $kind) {
            $id = 'rm_message_' . $kind;
            echo '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($labels[$kind]) . '</label></th>'
                . '<td><textarea class="large-text" rows="2" id="' . esc_attr($id) . '" name="message_'
                . esc_attr($kind) . '" maxlength="' . esc_attr((string) PlatformSettings::MAX_MESSAGE) . '">'
                . esc_textarea($settings['messages'][$kind] ?? '') . '</textarea></td></tr>';
        }
        echo '</tbody></table>';
        submit_button(__('Save settings', 'rental-manager'), 'secondary');
        echo '</form></details>';
    }

    public function renderDetail(string $publicId): void
    {
        try {
            $detail = $this->detail($publicId);
        } catch (NotFound) {
            echo '<div class="notice notice-error"><p>' . esc_html__('No account with this id.', 'rental-manager')
                . '</p></div>';
            return;
        }
        /** @var array{id: int, public_id: string, name: string, admin_status: string, plan_code: ?string,
         *     plan_name: ?string, plan_version: ?int, status: ?string, trial_ends_at: ?string,
         *     current_period_end: ?string, created_at: string} $account */
        $account = $detail['account'];
        /** @var array{mode: string, banner: ?array{kind: string, ends_at: ?string, message: string}} $access */
        $access = $detail['access'];
        self::notices();
        echo '<p><a href="' . esc_url(add_query_arg('page', AccountsAdminPage::SLUG, admin_url('admin.php'))) . '">'
            . esc_html__('All accounts', 'rental-manager') . '</a></p>';
        echo '<h2>' . esc_html($account['name']) . ' <code>' . esc_html($account['public_id']) . '</code></h2>';
        echo '<table class="widefat striped" style="max-width:48rem"><tbody>';
        self::fact(__('Plan', 'rental-manager'), (string) ($account['plan_name'] ?? '—')
            . ($account['plan_version'] === null ? '' : ' (v' . $account['plan_version'] . ')'));
        self::fact(__('Subscription', 'rental-manager'), self::statusLabels()[(string) $account['status']] ?? '—');
        self::fact(__('Ends', 'rental-manager'), self::endsAt($account));
        self::fact(__('Account status', 'rental-manager'), self::adminStatusLabels()[$account['admin_status']] ?? '');
        self::fact(__('Access', 'rental-manager'), self::modeLabels()[$access['mode']] ?? '');
        echo '</tbody></table>';

        echo '<h3>' . esc_html__('Usage and limits', 'rental-manager') . '</h3>';
        echo '<table class="widefat striped" style="max-width:48rem"><thead><tr><th>'
            . esc_html__('Limit', 'rental-manager') . '</th><th>' . esc_html__('Value', 'rental-manager') . '</th><th>'
            . esc_html__('Used', 'rental-manager') . '</th></tr></thead><tbody>';
        /** @var array<string, array{value: int, used: ?int}> $limits */
        $limits = $detail['limits'];
        foreach ($limits as $key => $limit) {
            $flag = EntitlementResolver::KEYS[$key] === EntitlementResolver::FLAG;
            $value = $flag ? ($limit['value'] === 1 ? __('On', 'rental-manager') : __('Off', 'rental-manager'))
                : (string) $limit['value'];
            echo '<tr><td>' . esc_html(self::keyLabels()[$key] ?? $key) . '</td><td>' . esc_html($value) . '</td><td>'
                . esc_html($limit['used'] === null ? '—' : (string) $limit['used']) . '</td></tr>';
        }
        echo '</tbody></table>';

        $this->renderActions($account, $detail);
        $this->renderOverrides($account['public_id'], $detail);
        $this->renderSupport($account['public_id'], $detail);
        $this->renderAudit($detail);
    }

    /**
     * @param array{public_id: string, admin_status: string} $account
     * @param array<string, mixed> $detail
     */
    private function renderActions(array $account, array $detail): void
    {
        echo '<h3>' . esc_html__('Actions', 'rental-manager') . '</h3>';
        echo '<p class="description">'
            . esc_html__('Every change needs a reason and is kept in the audit log.', 'rental-manager')
            . '</p><div class="rm-actions">';
        $id = $account['public_id'];
        $this->actionForm($id, 'extend', __('Extend subscription', 'rental-manager'), static function (): void {
            echo '<label>' . esc_html__('Active until (UTC date)', 'rental-manager')
                . ' <input type="date" name="until" required></label> ';
        });
        /** @var list<array{code: string, name: string}> $plans */
        $plans = $detail['plans'];
        $planFields = static function () use ($plans): void {
            echo '<label>' . esc_html__('Plan', 'rental-manager') . ' <select name="plan">';
            foreach ($plans as $plan) {
                echo '<option value="' . esc_attr($plan['code']) . '">' . esc_html($plan['name']) . '</option>';
            }
            echo '</select></label> ';
        };
        $this->actionForm($id, 'change_plan', __('Change plan', 'rental-manager'), $planFields);
        if ($account['admin_status'] === 'suspended') {
            $this->actionForm($id, 'reactivate', __('Reactivate account', 'rental-manager'), null);
        } else {
            $this->actionForm($id, 'suspend', __('Suspend account', 'rental-manager'), null);
        }
        $this->overrideForm(
            $id,
            __('Give a different limit', 'rental-manager'),
            false,
            '<label>' . esc_html__('New limit', 'rental-manager')
                . ' <input type="number" name="value" min="0" required></label> '
        );
        $this->overrideForm(
            $id,
            __('Turn a feature on or off', 'rental-manager'),
            true,
            '<label>' . esc_html__('State', 'rental-manager') . ' <select name="value"><option value="1">'
                . esc_html__('On', 'rental-manager') . '</option><option value="0">'
                . esc_html__('Off', 'rental-manager') . '</option></select></label> '
        );
        echo '</div>';
    }

    /**
     * One form for the numbered limits and one for the features, so nobody has to know that a feature is stored as
     * 0 or 1.
     *
     * @param string $value the HTML of the value's field, already escaped
     */
    private function overrideForm(string $publicId, string $label, bool $features, string $value): void
    {
        $this->actionForm($publicId, 'grant_override', $label, static function () use ($features, $value): void {
            echo '<label>' . ($features ? esc_html__('Feature', 'rental-manager')
                : esc_html__('Limit', 'rental-manager')) . ' <select name="key">';
            foreach (self::keyLabels() as $key => $name) {
                if ((EntitlementResolver::KEYS[$key] === EntitlementResolver::FLAG) === $features) {
                    echo '<option value="' . esc_attr($key) . '">' . esc_html($name) . '</option>';
                }
            }
            echo '</select></label> ' . $value . '<label>' . esc_html__('Expires (optional)', 'rental-manager')
                . ' <input type="date" name="expires_at"></label> ';
        });
    }

    /** @param array<string, mixed> $detail */
    private function renderOverrides(string $publicId, array $detail): void
    {
        echo '<h3>' . esc_html__('Overrides', 'rental-manager') . '</h3>';
        /** @var list<array{id: int, key: string, value: int, reason: string, expires_at: ?string,
         *     revoked_at: ?string, created_at: string}> $overrides */
        $overrides = $detail['overrides'];
        if ($overrides === []) {
            echo '<p>' . esc_html__('No overrides.', 'rental-manager') . '</p>';
            return;
        }
        echo '<table class="widefat striped"><thead><tr>';
        foreach (
            [
            __('Limit', 'rental-manager'), __('Value', 'rental-manager'), __('Reason', 'rental-manager'),
            __('Granted', 'rental-manager'), __('Expires', 'rental-manager'), __('State', 'rental-manager'), '',
            ] as $heading
        ) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        $now = gmdate('Y-m-d H:i:s');
        foreach ($overrides as $override) {
            $live = $override['revoked_at'] === null
                && ($override['expires_at'] === null || $override['expires_at'] > $now);
            $state = $override['revoked_at'] !== null ? __('Revoked', 'rental-manager')
                : ($live ? __('Live', 'rental-manager') : __('Expired', 'rental-manager'));
            echo '<tr><td>' . esc_html(self::keyLabels()[$override['key']] ?? $override['key']) . '</td><td>'
                . esc_html((string) $override['value']) . '</td><td>' . esc_html($override['reason']) . '</td><td>'
                . esc_html($override['created_at']) . '</td><td>' . esc_html($override['expires_at'] ?? '—')
                . '</td><td>' . esc_html($state) . '</td><td>';
            if ($override['revoked_at'] === null) {
                $id = $override['id'];
                $hidden = static function () use ($id): void {
                    echo '<input type="hidden" name="override" value="' . esc_attr((string) $id) . '">';
                };
                $this->actionForm($publicId, 'revoke_override', __('Revoke', 'rental-manager'), $hidden);
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }

    /** @param array<string, mixed> $detail */
    private function renderSupport(string $publicId, array $detail): void
    {
        echo '<h3>' . esc_html__('Support access', 'rental-manager') . '</h3>';
        echo '<p class="description">' . esc_html__(
            'The account owner approves or rejects the request in the app settings. Once approved, open the app '
                . 'and pick this account; every change you make there is audited as support.',
            'rental-manager'
        ) . ' <a href="' . esc_url(home_url('/app/')) . '">' . esc_html__('Open the app', 'rental-manager')
            . '</a></p>';
        $fields = static function (): void {
            echo '<label>' . esc_html__('Access', 'rental-manager') . ' <select name="scope"><option value="read_only">'
                . esc_html__('Read-only', 'rental-manager') . '</option><option value="read_write">'
                . esc_html__('Read and write', 'rental-manager') . '</option></select></label> <label>'
                . esc_html__('Hours (up to 72)', 'rental-manager')
                . ' <input type="number" name="hours" min="1" max="72" value="24" required></label> ';
        };
        $this->actionForm($publicId, 'request_support', __('Request support access', 'rental-manager'), $fields);
        /** @var list<array{scope: string, hours: int, reason: string, state: string, requested_at: ?string,
         *     expires_at: ?string}> $grants */
        $grants = $detail['support'];
        if ($grants === []) {
            return;
        }
        echo '<table class="widefat striped"><thead><tr>';
        foreach (
            [
            __('Access', 'rental-manager'), __('Hours', 'rental-manager'), __('Reason', 'rental-manager'),
            __('State', 'rental-manager'), __('Requested', 'rental-manager'), __('Ends', 'rental-manager'),
            ] as $heading
        ) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        $states = [
            'pending' => __('Waiting for the owner', 'rental-manager'),
            'active' => __('Live', 'rental-manager'),
            'expired' => __('Expired', 'rental-manager'),
            'rejected' => __('Rejected', 'rental-manager'),
            'revoked' => __('Revoked', 'rental-manager'),
            'lapsed' => __('Not answered in time', 'rental-manager'),
        ];
        foreach ($grants as $grant) {
            $scope = $grant['scope'] === 'read_write' ? __('Read and write', 'rental-manager')
                : __('Read-only', 'rental-manager');
            echo '<tr><td>' . esc_html($scope) . '</td><td>' . esc_html((string) $grant['hours']) . '</td><td>'
                . esc_html($grant['reason']) . '</td><td>' . esc_html($states[$grant['state']] ?? $grant['state'])
                . '</td><td>' . esc_html((string) $grant['requested_at']) . '</td><td>'
                . esc_html((string) ($grant['expires_at'] ?? '—')) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    /** @param array<string, mixed> $detail */
    private function renderAudit(array $detail): void
    {
        echo '<h3>' . esc_html__('Recent audit log', 'rental-manager') . '</h3>';
        /** @var list<array{action: string, entity_type: string, entity_id: ?int, actor_type: string,
         *     actor_user_id: ?int, reason: ?string, created_at: string}> $rows */
        $rows = $detail['audit'];
        echo '<table class="widefat striped"><thead><tr>';
        foreach (
            [
            __('When (UTC)', 'rental-manager'), __('Action', 'rental-manager'), __('By', 'rental-manager'),
            __('Reason', 'rental-manager'),
            ] as $heading
        ) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $user = $row['actor_user_id'] === null ? false : get_userdata($row['actor_user_id']);
            $by = AuditLabels::actor($row['actor_type']) . ($user === false ? '' : ' · ' . $user->display_name);
            echo '<tr><td>' . esc_html($row['created_at']) . '</td><td title="' . esc_attr($row['action']) . '">'
                . esc_html(AuditLabels::action($row['action'])) . '</td><td>' . esc_html($by)
                . '</td><td>' . esc_html($row['reason'] ?? '') . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    private function actionForm(string $publicId, string $operation, string $label, ?\Closure $fields): void
    {
        $title = $operation === 'revoke_override' ? '' : '<h4>' . esc_html($label) . '</h4>';
        echo '<form class="rm-action" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo wp_kses($title, ['h4' => []]);
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        echo '<input type="hidden" name="account" value="' . esc_attr($publicId) . '">';
        echo '<input type="hidden" name="operation" value="' . esc_attr($operation) . '">';
        wp_nonce_field(self::ACTION . '_' . $publicId);
        if ($fields !== null) {
            $fields();
        }
        echo '<label>' . esc_html__('Reason', 'rental-manager')
            . ' <input class="regular-text" type="text" name="reason"'
            . ' required maxlength="500"></label> ';
        submit_button($label, $operation === 'suspend' ? 'delete' : 'secondary', '', false);
        echo '</form>';
    }

    private static function notices(): void
    {
        $done = isset($_GET['rm_done']) ? sanitize_key(wp_unslash((string) $_GET['rm_done'])) : '';
        $invalid = isset($_GET['rm_invalid']) ? sanitize_text_field(wp_unslash((string) $_GET['rm_invalid'])) : '';
        $error = isset($_GET['rm_error']) ? sanitize_key(wp_unslash((string) $_GET['rm_error'])) : '';
        if ($done !== '') {
            echo '<div class="notice notice-success"><p>' . esc_html__('Saved.', 'rental-manager') . '</p></div>';
        } elseif ($invalid !== '') {
            $messages = [];
            foreach (explode(',', $invalid) as $field) {
                $messages[] = self::fieldMessage($field);
            }
            echo '<div class="notice notice-error"><p>' . esc_html(implode(' ', $messages)) . '</p></div>';
        } elseif ($error !== '') {
            echo '<div class="notice notice-error"><p>' . esc_html($error === 'not_found'
                ? __('That override is no longer live.', 'rental-manager')
                : __('The change could not be saved. Nothing was changed; please try again.', 'rental-manager'))
                . '</p></div>';
        }
    }

    public static function fieldMessage(string $field): string
    {
        return match ($field) {
            'reason' => __('Enter a reason of up to 500 characters.', 'rental-manager'),
            'until', 'expires_at' => __('Pick today or a later date.', 'rental-manager'),
            'plan' => __('Pick one of the plans.', 'rental-manager'),
            'key' => __('Pick one of the limits.', 'rental-manager'),
            'value' => __('Enter a whole number, zero or more.', 'rental-manager'),
            'scope' => __('Pick read-only or read and write.', 'rental-manager'),
            'hours' => __('Enter between 1 and 72 hours.', 'rental-manager'),
            default => __('Some fields are missing or invalid.', 'rental-manager'),
        };
    }

    /** @param array{status?: ?string, trial_ends_at?: ?string, current_period_end?: ?string} $row */
    private static function endsAt(array $row): string
    {
        $trial = ($row['status'] ?? null) === 'trial';
        $end = $trial ? ($row['trial_ends_at'] ?? null) : ($row['current_period_end'] ?? null);
        return $end === null ? '—' : substr($end, 0, 10);
    }

    private static function fact(string $label, string $value): void
    {
        echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>';
    }

    /**
     * @param list<string> $values
     * @param array<string, string> $labels
     */
    private static function select(string $name, array $values, string $current, array $labels, string $any): void
    {
        echo '<select name="' . esc_attr($name) . '" aria-label="' . esc_attr($any) . '"><option value="">'
            . esc_html($any) . '</option>';
        foreach ($values as $value) {
            echo '<option value="' . esc_attr($value) . '"' . selected($current, $value, false) . '>'
                . esc_html($labels[$value] ?? $value) . '</option>';
        }
        echo '</select> ';
    }

    /** @return array<string, string> */
    private static function adminStatusLabels(): array
    {
        return [
            'active' => __('Active', 'rental-manager'),
            'suspended' => __('Suspended', 'rental-manager'),
            'closed' => __('Closed', 'rental-manager'),
        ];
    }

    /** @return array<string, string> */
    private static function statusLabels(): array
    {
        return [
            'trial' => __('Trial', 'rental-manager'),
            'active' => __('Active', 'rental-manager'),
            'past_due' => __('Past due', 'rental-manager'),
            'expired' => __('Expired', 'rental-manager'),
            'cancelled' => __('Cancelled', 'rental-manager'),
        ];
    }

    /** @return array<string, string> */
    private static function modeLabels(): array
    {
        return [
            AccountStanding::FULL => __('Full', 'rental-manager'),
            AccountStanding::READ_ONLY => __('Read-only', 'rental-manager'),
            AccountStanding::BLOCKED => __('Blocked', 'rental-manager'),
        ];
    }

    /** @return array<string, string> */
    private static function keyLabels(): array
    {
        return [
            'units.max' => __('Units', 'rental-manager'),
            'users.max' => __('Staff users', 'rental-manager'),
            'storage.mb' => __('Storage (MB)', 'rental-manager'),
            'reports.advanced' => __('Advanced reports', 'rental-manager'),
            'receipts.qr' => __('QR code on receipts', 'rental-manager'),
        ];
    }

    private function scope(string $publicId): Container
    {
        $account = $this->store()->find($publicId)
            ?? throw new NotFound('account_not_found', 'The account does not exist.');
        return $this->root->scope(
            new AccountContext($account['id'], get_current_user_id(), null, 'system_admin', 'system_admin')
        );
    }

    private function store(): AccountAdminStore
    {
        $store = $this->root->get(AccountAdminStore::class);
        \assert($store instanceof AccountAdminStore);
        return $store;
    }

    private function settings(): PlatformSettings
    {
        $settings = $this->root->get(PlatformSettings::class);
        \assert($settings instanceof PlatformSettings);
        return $settings;
    }

    private static function posted(string $key, bool $text = false): string
    {
        if (!isset($_POST[$key])) {
            return '';
        }
        $value = wp_unslash((string) $_POST[$key]);
        return $text ? sanitize_textarea_field($value) : sanitize_text_field($value);
    }

    private static function requireSystemAdmin(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage accounts.', 'rental-manager'), '', ['response' => 403]);
        }
    }
}
