<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // storage_key points into Kernel\Storage (`<account public id>/<random>`); the file itself never sits here.
        // owner_type/owner_id name the entity of another module that claimed the document through DocumentLinker.
        $schema->createTable('documents', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            type VARCHAR(32) NOT NULL,
            sensitivity VARCHAR(16) NOT NULL,
            status VARCHAR(16) NOT NULL,
            storage_key VARCHAR(64) NOT NULL,
            mime VARCHAR(64) NOT NULL,
            size_bytes BIGINT UNSIGNED NOT NULL,
            name VARCHAR(190) NOT NULL,
            checksum CHAR(64) NOT NULL,
            owner_type VARCHAR(32) NULL,
            owner_id BIGINT UNSIGNED NULL,
            renter_id BIGINT UNSIGNED NULL,
            internal TINYINT(1) NOT NULL DEFAULT 0,
            uploaded_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            attached_at DATETIME NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY storage_identity (storage_key),
            KEY account_owner (account_id, owner_type, owner_id),
            KEY account_status_created (account_id, status, created_at),
            KEY status_created (status, created_at)
        ');
    }
};
