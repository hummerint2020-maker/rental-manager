<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // The deductions of a deposit settlement (DOMAIN §12), in the order staff entered them. A damage or other
        // line carries its own amount. An unpaid_charge line names a charge; its amount is what was still owed on
        // it when the settlement was finalized, and transaction_id is the deposit_application that paid it.
        $schema->createTable('deposit_settlement_lines', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            settlement_id BIGINT UNSIGNED NOT NULL,
            position INT UNSIGNED NOT NULL,
            type VARCHAR(16) NOT NULL,
            description VARCHAR(255) NULL,
            amount BIGINT NULL,
            charge_id BIGINT UNSIGNED NULL,
            transaction_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            KEY account_settlement (account_id, settlement_id, position)
        ');
    }
};
