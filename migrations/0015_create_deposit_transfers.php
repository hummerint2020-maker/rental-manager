<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // A renewal that keeps the deposit (DOMAIN §6). A deposit moves once, so from_contract_id is unique; the held
        // amount stays derived from allocations (DOMAIN §12).
        $schema->createTable('deposit_transfers', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            from_contract_id BIGINT UNSIGNED NOT NULL,
            to_contract_id BIGINT UNSIGNED NOT NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY account_from (account_id, from_contract_id),
            UNIQUE KEY account_to (account_id, to_contract_id)
        ');
    }
};
