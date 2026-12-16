<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // Every action on a payment submission, oldest first (DOMAIN §9: no silent edits). `snapshot` is JSON of
        // the fields the action set or changed; actor_role says whether the renter or staff acted.
        $schema->createTable('submission_events', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            submission_id BIGINT UNSIGNED NOT NULL,
            actor_id BIGINT UNSIGNED NULL,
            actor_role VARCHAR(16) NOT NULL,
            action VARCHAR(32) NOT NULL,
            reason_code VARCHAR(32) NULL,
            note VARCHAR(1000) NULL,
            snapshot TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            KEY account_submission (account_id, submission_id, id)
        ');
    }
};
