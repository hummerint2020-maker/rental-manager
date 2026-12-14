<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // Rent changes of an active contract from an effective date (DOMAIN §6, amendment; MVP: rent only). The
        // contract keeps its original terms; this table is the history of what changed and when.
        $schema->createTable('contract_amendments', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            contract_id BIGINT UNSIGNED NOT NULL,
            effective_date DATE NOT NULL,
            rent_amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            charges_replaced INT UNSIGNED NOT NULL DEFAULT 0,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_contract (account_id, contract_id, effective_date)
        ');
    }
};
