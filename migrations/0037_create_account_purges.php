<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // The record of each account purge (PLAN T11.5). A purge removes the account's audit log with the rest of its
        // rows, so this table is what keeps who removed which account, when, why, and how many rows went.
        $schema->createTable('account_purges', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            account_public_id CHAR(26) NOT NULL,
            purged_by_user_id BIGINT UNSIGNED NOT NULL,
            reason VARCHAR(500) NOT NULL,
            counts_json TEXT NOT NULL,
            purged_at DATETIME NOT NULL,
            KEY purged (purged_at),
            KEY account_public (account_public_id)
        ');
    }
};
