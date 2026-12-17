<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // An owner's data export (PLAN T9.5): a ZIP built by a background job, kept in Kernel\Storage under
        // storage_key and downloadable until expires_at. A daily job removes the file after that and clears the key.
        $schema->createTable('exports', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            requested_by BIGINT UNSIGNED NOT NULL,
            include_documents TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL,
            storage_key VARCHAR(64) NULL,
            size_bytes BIGINT UNSIGNED NULL,
            completed_at DATETIME NULL,
            expires_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_created (account_id, created_at),
            KEY status_expires (status, expires_at)
        ');
    }
};
