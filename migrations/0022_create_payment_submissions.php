<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // A renter's "I paid" claim with its proof (DOMAIN §9). It is not money: staff approve it into a payment
        // transaction (PLAN T6.2), which then points back with source_submission_id. claimed_amount is in minor
        // units of `currency`; transaction_id, decided_by and decided_at are set when staff decide.
        $schema->createTable('payment_submissions', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            renter_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(32) NOT NULL,
            claimed_amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            paid_on DATE NOT NULL,
            method VARCHAR(32) NOT NULL,
            reference VARCHAR(190) NULL,
            note VARCHAR(1000) NULL,
            transaction_id BIGINT UNSIGNED NULL,
            decided_by BIGINT UNSIGNED NULL,
            decided_at DATETIME NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_status_created (account_id, status, created_at),
            KEY account_renter_created (account_id, renter_id, created_at),
            KEY account_reference (account_id, reference)
        ');
    }
};
