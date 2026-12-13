<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

/** One settings row per account (DOMAIN §20: account_id is the natural key). */
return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('account_settings', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            timezone VARCHAR(64) NOT NULL,
            currency CHAR(3) NOT NULL,
            locale VARCHAR(10) NOT NULL,
            receipt_prefix VARCHAR(20) NOT NULL,
            display_name VARCHAR(190) NULL,
            rounding_mode VARCHAR(16) NOT NULL,
            rounding_unit INT UNSIGNED NOT NULL,
            default_grace_days SMALLINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_settings (account_id),
            UNIQUE KEY account_identity (account_id, id)
        ');
    }
};
