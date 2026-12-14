<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // Money moving in or out for a renter (DOMAIN §10, §11, §20). Only what opening balances need comes now
        // (PLAN T4.4); payments, reversals and refunds build on the same table in Phase 5. Amounts are positive minor
        // units of `currency`; direction says which way the money went.
        $schema->createTable('transactions', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            renter_id BIGINT UNSIGNED NOT NULL,
            contract_id BIGINT UNSIGNED NULL,
            direction VARCHAR(8) NOT NULL,
            kind VARCHAR(24) NOT NULL,
            status VARCHAR(16) NOT NULL,
            amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            received_on DATE NOT NULL,
            method VARCHAR(32) NULL,
            reference VARCHAR(190) NULL,
            source_submission_id BIGINT UNSIGNED NULL,
            reverses_transaction_id BIGINT UNSIGNED NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY account_submission (account_id, source_submission_id),
            UNIQUE KEY account_reverses (account_id, reverses_transaction_id),
            KEY account_renter_received (account_id, renter_id, received_on),
            KEY account_contract (account_id, contract_id)
        ');
    }
};
