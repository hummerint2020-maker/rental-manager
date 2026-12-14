<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // id_number_enc holds the national id sealed by Kernel\Security\FieldCipher; only the last four stay readable.
        $schema->createTable('renters', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            party_type VARCHAR(16) NOT NULL,
            full_name VARCHAR(190) NOT NULL,
            mobile VARCHAR(32) NULL,
            email VARCHAR(190) NULL,
            id_number_enc VARCHAR(255) NULL,
            id_number_last4 CHAR(4) NULL,
            employer VARCHAR(190) NULL,
            emergency_contact TEXT NULL,
            archived_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_archived_name (account_id, archived_at, full_name)
        ');
    }
};
