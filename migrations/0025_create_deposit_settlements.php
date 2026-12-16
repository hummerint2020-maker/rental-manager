<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // How a contract's deposit was settled (DOMAIN §12): a draft staff edit, then finalized and never changed.
        // A correction reverses its transactions and marks it reversed, which clears open_contract_id so the
        // contract can get a new settlement; the unique key keeps one live settlement per contract. held, refund
        // and shortfall amounts are minor units of `currency`, fixed when the settlement is finalized.
        $schema->createTable('deposit_settlements', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            contract_id BIGINT UNSIGNED NOT NULL,
            open_contract_id BIGINT UNSIGNED NULL,
            renter_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(16) NOT NULL,
            currency CHAR(3) NOT NULL,
            settled_on DATE NULL,
            refund_method VARCHAR(32) NULL,
            refund_reference VARCHAR(190) NULL,
            note VARCHAR(1000) NULL,
            held_amount BIGINT NULL,
            refund_amount BIGINT NULL,
            shortfall_amount BIGINT NULL,
            refund_transaction_id BIGINT UNSIGNED NULL,
            finalized_by BIGINT UNSIGNED NULL,
            finalized_at DATETIME NULL,
            reversed_by BIGINT UNSIGNED NULL,
            reversed_at DATETIME NULL,
            reverse_reason VARCHAR(500) NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY account_open_contract (account_id, open_contract_id),
            KEY account_contract (account_id, contract_id)
        ');
    }
};
