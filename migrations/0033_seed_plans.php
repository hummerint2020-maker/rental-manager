<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

/**
 * Seeds the MVP entitlement keys and the Starter, Standard and Pro plans (version 1), and gives every existing
 * account an active Pro subscription with no end date, so accounts made before plans keep working as they did
 * (PLAN T9.1). Every write can run twice without changing anything.
 */
return new class implements Migration {
    private const KINDS = [
        'units.max' => 'limit',
        'users.max' => 'limit',
        'storage.mb' => 'limit',
        'reports.advanced' => 'flag',
        'receipts.qr' => 'flag',
    ];

    /** Defaults recorded in docs/QUESTIONS.md (T9.1); flags are 1 for on. */
    private const PLANS = [
        'starter' => ['Starter', ['units.max' => 10, 'users.max' => 2, 'storage.mb' => 500,
            'reports.advanced' => 0, 'receipts.qr' => 0]],
        'standard' => ['Standard', ['units.max' => 50, 'users.max' => 5, 'storage.mb' => 2048,
            'reports.advanced' => 1, 'receipts.qr' => 0]],
        'pro' => ['Pro', ['units.max' => 500, 'users.max' => 20, 'storage.mb' => 10240,
            'reports.advanced' => 1, 'receipts.qr' => 1]],
    ];

    public function up(Schema $schema): void
    {
        $now = gmdate('Y-m-d H:i:s');
        foreach (self::KINDS as $key => $kind) {
            $schema->write(
                'INSERT IGNORE INTO {entitlement_definitions} (entitlement_key, kind, created_at) VALUES (%s, %s, %s)',
                $key,
                $kind,
                $now
            );
        }
        foreach (self::PLANS as $code => [$name, $values]) {
            $schema->write(
                'INSERT IGNORE INTO {plans} (code, name, created_at, updated_at) VALUES (%s, %s, %s, %s)',
                $code,
                $name,
                $now,
                $now
            );
            $schema->write(
                'INSERT IGNORE INTO {plan_versions} (plan_id, version, created_at) '
                    . 'SELECT id, 1, %s FROM {plans} WHERE code = %s',
                $now,
                $code
            );
            foreach ($values as $key => $value) {
                $schema->write(
                    'INSERT IGNORE INTO {plan_entitlements} (plan_version_id, entitlement_key, value) '
                        . 'SELECT v.id, %s, %d FROM {plan_versions} v JOIN {plans} p ON p.id = v.plan_id '
                        . 'WHERE p.code = %s AND v.version = 1',
                    $key,
                    $value,
                    $code
                );
            }
        }
        $schema->write(
            'INSERT IGNORE INTO {subscriptions} (account_id, plan_version_id, status, created_at, updated_at) '
                . "SELECT a.id, v.id, 'active', %s, %s FROM {accounts} a JOIN {plan_versions} v "
                . "JOIN {plans} p ON p.id = v.plan_id WHERE p.code = 'pro' AND v.version = 1",
            $now,
            $now
        );
    }
};
