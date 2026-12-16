<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // Money spent on a unit (DOMAIN §14). When the renter is responsible, charge_id is the utility or
        // maintenance charge Billing created for it. A deleted expense keeps its row (deleted_at) so its audit
        // trail and attached invoices still point somewhere; it is never shown again.
        $schema->createTable('expenses', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NOT NULL,
            spent_on DATE NOT NULL,
            category VARCHAR(32) NOT NULL,
            amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            supplier VARCHAR(190) NULL,
            method VARCHAR(32) NULL,
            note VARCHAR(1000) NULL,
            responsibility VARCHAR(16) NOT NULL,
            charge_id BIGINT UNSIGNED NULL,
            archived_at DATETIME NULL,
            deleted_at DATETIME NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_id (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_spent (account_id, spent_on),
            KEY account_unit_spent (account_id, unit_id, spent_on)
        ');
    }
};
