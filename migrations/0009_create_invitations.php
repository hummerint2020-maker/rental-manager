<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('invitations', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            role VARCHAR(16) NOT NULL,
            renter_id BIGINT UNSIGNED NULL,
            email VARCHAR(190) NULL,
            mobile VARCHAR(20) NULL,
            token_hash CHAR(64) NOT NULL,
            status VARCHAR(16) NOT NULL,
            expires_at DATETIME NOT NULL,
            invited_by_user_id BIGINT UNSIGNED NOT NULL,
            accepted_user_id BIGINT UNSIGNED NULL,
            accepted_at DATETIME NULL,
            revoked_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY token_identity (token_hash),
            KEY account_status (account_id, status, expires_at)
        ');
    }
};
