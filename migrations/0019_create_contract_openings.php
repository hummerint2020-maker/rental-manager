<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // The opening balance a draft contract carries until activation records it (DOMAIN §6, PLAN T4.4): arrears,
        // the deposit already held and the renter's credit, as JSON in minor units of the account currency.
        $schema->createTable('contract_openings', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            contract_id BIGINT UNSIGNED NOT NULL,
            payload TEXT NOT NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY account_contract (account_id, contract_id)
        ');
    }
};
