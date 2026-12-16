<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

/**
 * Plans, entitlements and subscriptions (PLAN T9.1, DOMAIN §16, §20). The seed rows come in 0033, because MySQL
 * commits each DDL statement on its own.
 */
return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('entitlement_definitions', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            entitlement_key VARCHAR(64) NOT NULL,
            kind VARCHAR(8) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY entitlement_key (entitlement_key)
        ');
        $schema->createTable('plans', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(32) NOT NULL,
            name VARCHAR(100) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY code (code)
        ');
        // A plan's values never change once accounts use them; a new version holds new values.
        $schema->createTable('plan_versions', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            plan_id BIGINT UNSIGNED NOT NULL,
            version INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY plan_version (plan_id, version)
        ');
        $schema->createTable('plan_entitlements', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            plan_version_id BIGINT UNSIGNED NOT NULL,
            entitlement_key VARCHAR(64) NOT NULL,
            value BIGINT NOT NULL,
            UNIQUE KEY version_key (plan_version_id, entitlement_key)
        ');
        // One subscription per account; status and dates drive the access mode (DOMAIN §3, T9.2).
        $schema->createTable('subscriptions', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            plan_version_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(16) NOT NULL,
            trial_ends_at DATETIME NULL,
            current_period_end DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_subscription (account_id),
            UNIQUE KEY account_identity (account_id, id)
        ');
        // A platform admin's override replaces the plan value until it expires or is revoked (DOMAIN §16).
        $schema->createTable('account_overrides', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            entitlement_key VARCHAR(64) NOT NULL,
            value BIGINT NOT NULL,
            reason VARCHAR(500) NOT NULL,
            granted_by BIGINT UNSIGNED NOT NULL,
            expires_at DATETIME NULL,
            revoked_at DATETIME NULL,
            revoked_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            KEY account_key (account_id, entitlement_key, revoked_at)
        ');
    }
};
