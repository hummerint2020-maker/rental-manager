<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('outbox', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL UNIQUE,
            account_id BIGINT UNSIGNED NOT NULL,
            event_name VARCHAR(100) NOT NULL,
            payload_json LONGTEXT NOT NULL,
            listeners_json LONGTEXT NOT NULL,
            next_listener INT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL,
            attempts INT UNSIGNED NOT NULL DEFAULT 0,
            available_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            KEY dispatch_due (status, available_at, id)
        ');
    }
};
