<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // Support access grants (DOMAIN §17, PLAN T9.4), owned by Identity. A System Admin requests one with a scope
        // (read_only or read_write), a duration of up to 72 hours and a reason; the account owner approves or
        // rejects it. expires_at is set on approval (approved_at + hours). A grant ends by revocation or by its
        // expiry, which is read from the dates, so no job has to close it.
        $schema->createTable('support_grants', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            public_id CHAR(26) NOT NULL,
            admin_user_id BIGINT UNSIGNED NOT NULL,
            scope VARCHAR(16) NOT NULL,
            hours SMALLINT UNSIGNED NOT NULL,
            reason VARCHAR(500) NOT NULL,
            status VARCHAR(16) NOT NULL,
            decided_by BIGINT UNSIGNED NULL,
            decided_at DATETIME NULL,
            expires_at DATETIME NULL,
            revoked_by BIGINT UNSIGNED NULL,
            revoked_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_id (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_status (account_id, status),
            KEY admin_status (admin_user_id, status, expires_at)
        ');
    }
};
