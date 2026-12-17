<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Health;

use RentalManager\Kernel\Migrations\AdminRecovery;

final class AdminPage
{
    public static function register(): void
    {
        $page = new self();
        add_action('admin_menu', [$page, 'menu']);
        add_action('admin_post_rm_health_pdf', [new PdfDownload(), 'send']);
        SchedulerProbe::register();
        (new AdminRecovery())->register();
    }

    public function menu(): void
    {
        add_menu_page(
            __('Rental Manager', 'rental-manager'),
            __('Rental Manager', 'rental-manager'),
            'manage_options',
            'rental-manager',
            [$this, 'render']
        );
        add_submenu_page(
            'rental-manager',
            __('System Health', 'rental-manager'),
            __('System Health', 'rental-manager'),
            'manage_options',
            'rental-manager-health',
            [$this, 'render']
        );
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You are not allowed to view System Health.', 'rental-manager'),
                '',
                ['response' => 403]
            );
        }
        $results = Checks::currentInformation();
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            check_admin_referer('rm_health_checks');
            $results = (new Checks())->run();
        }
        array_push($results, ...OperationalChecks::run($GLOBALS['wpdb']));
        $recovery = new AdminRecovery();
        $results[] = $recovery->result();
        echo '<div class="wrap"><h1>' . esc_html__('System Health', 'rental-manager') . '</h1><p>';
        echo esc_html__(
            'Run hosting diagnostics. Temporary database tables and files are removed; '
                . 'a scheduler canary may stay pending.',
            'rental-manager'
        );
        echo '</p><form method="post">';
        wp_nonce_field('rm_health_checks');
        submit_button(__('Run checks', 'rental-manager'));
        echo '</form><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="rm_health_pdf">';
        wp_nonce_field('rm_health_pdf');
        submit_button(__('Download sample PDF', 'rental-manager'), 'secondary');
        echo '</form><table class="widefat"><thead><tr><th>';
        echo esc_html__('Check', 'rental-manager') . '</th><th>' . esc_html__('Status', 'rental-manager') . '</th><th>';
        echo esc_html__('Details', 'rental-manager') . '</th></tr></thead><tbody>';
        $statuses = [
            'pass' => __('Pass', 'rental-manager'),
            'fail' => __('Fail', 'rental-manager'),
            'warn' => __('Warning', 'rental-manager'),
            'pending' => __('Pending', 'rental-manager'),
            'info' => __('Information', 'rental-manager'),
        ];
        foreach ($results as $result) {
            echo '<tr><td>' . esc_html(__($result->message, 'rental-manager')) . '</td><td>';
            $detail = $result->status === 'info' && $result->detail === ''
                ? __('Not reported', 'rental-manager')
                // Versions have no catalog entry and come back unchanged; fixed notes such as storage modes translate.
                : __($result->detail, 'rental-manager');
            echo esc_html($statuses[$result->status]) . '</td><td>' . esc_html($detail) . '</td></tr>';
        }
        echo '</tbody></table>';
        $this->errors();
        $recovery->render();
        echo '</div>';
    }

    /** The newest server errors, so a request id a user reports can be found here (PLAN T11.4). */
    private function errors(): void
    {
        echo '<h2>' . esc_html__('Recent errors', 'rental-manager') . '</h2>';
        $rows = ErrorLog::recent(50);
        if ($rows === []) {
            echo '<p>' . esc_html__('No errors have been logged.', 'rental-manager') . '</p>';
            return;
        }
        echo '<p>' . esc_html__('Errors are kept for 30 days. Times are UTC.', 'rental-manager') . '</p>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach (
            [__('Time', 'rental-manager'), __('Request', 'rental-manager'), __('Where', 'rental-manager'),
                __('Error', 'rental-manager')] as $heading
        ) {
            echo '<th>' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $where = $row['source'] === 'rest'
                ? trim(($row['method'] ?? '') . ' ' . ($row['route'] ?? '') . ' ' . ($row['status'] ?? ''))
                : trim(($row['file'] ?? '') . ':' . ($row['line'] ?? ''), ':');
            $error = (string) $row['level'] . ' ' . (string) $row['error_class'] . ': ' . (string) $row['message'];
            echo '<tr><td>' . esc_html((string) $row['occurred_at']) . '</td><td><code>'
                . esc_html((string) ($row['request_id'] ?? '')) . '</code></td><td>' . esc_html($where) . '</td><td>'
                . esc_html($error) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
}
