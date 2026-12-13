<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('idempotency_keys', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            key_hash CHAR(64) NOT NULL,
            fingerprint CHAR(64) NOT NULL,
            state VARCHAR(16) NOT NULL,
            response_status SMALLINT UNSIGNED NULL,
            response_body MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL,
            completed_at DATETIME NULL,
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY idempotency_identity (account_id, user_id, key_hash),
            KEY created (created_at)
        ');
    }
};
