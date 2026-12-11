<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('audit_log', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            actor_type VARCHAR(64) NOT NULL,
            actor_user_id BIGINT UNSIGNED NULL,
            membership_id BIGINT UNSIGNED NULL,
            actor_role VARCHAR(64) NOT NULL,
            on_behalf_of_account BIGINT UNSIGNED NULL,
            action VARCHAR(100) NOT NULL,
            entity_type VARCHAR(64) NOT NULL,
            entity_id BIGINT UNSIGNED NOT NULL,
            diff_json LONGTEXT NOT NULL,
            meta_json LONGTEXT NOT NULL,
            request_id VARCHAR(64) NOT NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            KEY account_created (account_id, created_at),
            KEY account_entity (account_id, entity_type, entity_id)
        ');
    }
};
