<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use RuntimeException;
use wpdb;

/**
 * Test schema. Accounts, settings and memberships are the production tables from T2.1; renters and
 * probe stay test-only until their modules exist, and reference the production accounts table.
 */
final class FixtureSchema
{
    private const PRODUCTION = [
        'accounts' => 'accounts', 'settings' => 'account_settings', 'memberships' => 'memberships',
        'plans' => 'plans', 'plan_versions' => 'plan_versions', 'subscriptions' => 'subscriptions',
        'account_overrides' => 'account_overrides',
    ];
    private const TEST_ONLY = ['renters', 'probe'];

    public static function table(wpdb $db, string $name): string
    {
        if (!preg_match('/^[a-z0-9_]+$/iD', $db->prefix)) {
            throw new RuntimeException('Invalid fixture table identifier.');
        }
        if (isset(self::PRODUCTION[$name])) {
            return $db->prefix . 'rm_' . self::PRODUCTION[$name];
        }
        if (!in_array($name, self::TEST_ONLY, true)) {
            throw new RuntimeException('Invalid fixture table identifier.');
        }
        return $db->prefix . 'rm_test_' . $name;
    }

    public static function create(wpdb $db): void
    {
        $accounts = self::table($db, 'accounts');
        $renters = self::table($db, 'renters');
        $base = 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, '
            . 'account_id BIGINT UNSIGNED NOT NULL, public_id CHAR(26) NOT NULL UNIQUE, '
            . 'UNIQUE KEY account_identity (account_id, id), '
            . 'FOREIGN KEY (account_id) REFERENCES `' . $accounts . '` (id), ';
        $definitions = [
            'renters' => $base . 'full_name VARCHAR(100) NOT NULL, portal_user_id BIGINT UNSIGNED NULL',
            'probe' => $base . 'note VARCHAR(100) NOT NULL, renter_id BIGINT UNSIGNED NULL, '
                . 'FOREIGN KEY (account_id, renter_id) REFERENCES `' . $renters . '` (account_id, id)',
        ];
        // Rebuilt each run so a reused test database never keeps an older fixture shape (before T2.5 the
        // accounts, settings and memberships fixtures were rm_test_* tables too).
        foreach (['probe', 'memberships', 'renters', 'settings', 'accounts'] as $stale) {
            self::query($db, 'DROP TABLE IF EXISTS `' . $db->prefix . 'rm_test_' . $stale . '`');
        }
        foreach ($definitions as $name => $definition) {
            self::query($db, 'CREATE TABLE IF NOT EXISTS `' . self::table($db, $name) . '` (' . $definition
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci');
        }
    }

    public static function query(wpdb $db, string $sql): void
    {
        if ($db->query($sql) === false) {
            throw new RuntimeException('Fixture database failure: ' . $db->last_error);
        }
    }
}
