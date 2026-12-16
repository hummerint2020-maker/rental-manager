<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // The charges a renter says a submission pays (DOMAIN §9). Intention only: allocations are made when staff
        // approve, and the approver may split the money differently.
        $schema->createTable('submission_items', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            submission_id BIGINT UNSIGNED NOT NULL,
            charge_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY submission_charge (account_id, submission_id, charge_id),
            KEY account_charge (account_id, charge_id)
        ');
    }
};
