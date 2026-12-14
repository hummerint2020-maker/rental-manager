<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // One receipt per incoming payment (DOMAIN §11). The number comes from rm_sequences per account and year;
        // `snapshot` is the immutable JSON the receipt and its PDF are rendered from. renter_id, received_on and
        // amount repeat the snapshot so the register can filter and sort without parsing JSON.
        $schema->createTable('receipts', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            transaction_id BIGINT UNSIGNED NOT NULL,
            renter_id BIGINT UNSIGNED NOT NULL,
            receipt_number VARCHAR(40) NOT NULL,
            status VARCHAR(16) NOT NULL,
            received_on DATE NOT NULL,
            amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            snapshot MEDIUMTEXT NOT NULL,
            issued_at DATETIME NOT NULL,
            voided_at DATETIME NULL,
            voided_by BIGINT UNSIGNED NULL,
            void_reason VARCHAR(500) NULL,
            replaces_receipt_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY transaction_identity (transaction_id),
            UNIQUE KEY account_number (account_id, receipt_number),
            KEY account_received (account_id, received_on),
            KEY account_renter_received (account_id, renter_id, received_on)
        ');
    }
};
