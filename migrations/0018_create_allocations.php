<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // The part of a transaction that went to one charge (DOMAIN §10, §20). A reversal marks reversed_at instead
        // of deleting the row, so a charge's paid amount is the sum of its live allocations.
        $schema->createTable('allocations', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            transaction_id BIGINT UNSIGNED NOT NULL,
            charge_id BIGINT UNSIGNED NOT NULL,
            amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            reversed_at DATETIME NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            KEY account_charge (account_id, charge_id),
            KEY account_transaction (account_id, transaction_id)
        ');
    }
};
