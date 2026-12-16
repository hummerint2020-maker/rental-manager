<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // A repair request on a unit (DOMAIN §14). renter_id is set when a renter reported it, so they see it;
        // expense_id is the expense its cost became when it was resolved. Photos are documents owned by the request
        // or by one of its updates.
        $schema->createTable('maintenance_requests', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NOT NULL,
            renter_id BIGINT UNSIGNED NULL,
            title VARCHAR(190) NOT NULL,
            description VARCHAR(4000) NULL,
            status VARCHAR(16) NOT NULL,
            assignee VARCHAR(190) NULL,
            expense_id BIGINT UNSIGNED NULL,
            reported_by BIGINT UNSIGNED NULL,
            reporter_type VARCHAR(8) NOT NULL,
            resolved_at DATETIME NULL,
            closed_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_id (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_status (account_id, status, id),
            KEY account_renter (account_id, renter_id, id),
            KEY account_unit (account_id, unit_id, id)
        ');
        // Each note, photo set or status change on a request, oldest first.
        $schema->createTable('maintenance_updates', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            request_id BIGINT UNSIGNED NOT NULL,
            author_id BIGINT UNSIGNED NULL,
            author_type VARCHAR(8) NOT NULL,
            status_from VARCHAR(16) NULL,
            status_to VARCHAR(16) NULL,
            note VARCHAR(2000) NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY public_id (public_id),
            UNIQUE KEY account_identity (account_id, id),
            KEY account_request (account_id, request_id, id)
        ');
    }
};
