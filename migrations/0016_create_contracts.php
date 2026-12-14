<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // DOMAIN §6 and §20. Money in minor units of `currency`; percents in basis points.
        $schema->createTable('contracts', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NOT NULL,
            renter_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(16) NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            tracking_start_date DATE NULL,
            termination_date DATE NULL,
            rent_amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            frequency TINYINT UNSIGNED NOT NULL,
            due_day TINYINT UNSIGNED NULL,
            grace_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            late_fee_type VARCHAR(16) NOT NULL,
            late_fee_value BIGINT NOT NULL DEFAULT 0,
            increase_type VARCHAR(16) NOT NULL,
            increase_value BIGINT NOT NULL DEFAULT 0,
            deposit_amount BIGINT NOT NULL DEFAULT 0,
            deposit_carried_over TINYINT(1) NOT NULL DEFAULT 0,
            renews_contract_id BIGINT UNSIGNED NULL,
            terms TEXT NULL,
            activated_at DATETIME NULL,
            closed_at DATETIME NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_unit_status (account_id, unit_id, status),
            KEY account_renter (account_id, renter_id),
            KEY account_renews (account_id, renews_contract_id)
        ');
    }
};
