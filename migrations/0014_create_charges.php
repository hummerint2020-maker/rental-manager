<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // period_key repeats period_start while the charge is live and is cleared when it is cancelled, so the
        // "one charge per contract, type and period" key (DOMAIN §7) lets an amendment create the period again.
        $schema->createTable('charges', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            contract_id BIGINT UNSIGNED NULL,
            renter_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NULL,
            type VARCHAR(20) NOT NULL,
            status VARCHAR(16) NOT NULL,
            period_start DATE NULL,
            period_end DATE NULL,
            period_key DATE NULL,
            due_date DATE NOT NULL,
            grace_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            amount BIGINT NOT NULL,
            currency CHAR(3) NOT NULL,
            paid_amount_cache BIGINT NOT NULL DEFAULT 0,
            description VARCHAR(190) NULL,
            source_charge_id BIGINT UNSIGNED NULL,
            late_fee_stage TINYINT UNSIGNED NULL,
            waived_amount BIGINT NULL,
            waive_reason VARCHAR(500) NULL,
            closed_at DATETIME NULL,
            closed_by BIGINT UNSIGNED NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY contract_period (account_id, contract_id, type, period_key),
            UNIQUE KEY late_fee_source (account_id, source_charge_id, late_fee_stage),
            KEY account_status_due (account_id, status, due_date),
            KEY account_renter_due (account_id, renter_id, due_date),
            KEY account_contract (account_id, contract_id)
        ');
    }
};
