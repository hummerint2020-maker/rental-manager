<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // One-time sign-in codes (PLAN T12.4), a platform table like login_identifiers: codes belong to users, not
        // accounts. One row per user, so a new code replaces the old one. code_hash is a keyed hash of the code;
        // the code itself is never stored.
        $schema->createTable('sign_in_codes', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            code_hash CHAR(64) NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY user_identity (user_id)
        ');
    }
};
