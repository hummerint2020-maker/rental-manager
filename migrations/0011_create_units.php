<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('units', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(190) NOT NULL,
            type VARCHAR(16) NOT NULL,
            availability_flag VARCHAR(16) NOT NULL,
            address VARCHAR(500) NULL,
            notes TEXT NULL,
            archived_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_archived_name (account_id, archived_at, name)
        ');
    }
};
