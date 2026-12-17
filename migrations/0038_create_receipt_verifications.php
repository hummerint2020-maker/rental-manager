<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // The public verification token of each receipt (PLAN T12.1). token_hash (SHA-256 of the token) is what a
        // public lookup searches; token_sealed is the token encrypted with the field key, so the same link can be
        // printed again on a remade PDF. The raw token is never stored.
        $schema->createTable('receipt_verifications', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            receipt_id BIGINT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            token_sealed VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY receipt_identity (receipt_id),
            UNIQUE KEY token_identity (token_hash)
        ');
    }
};
