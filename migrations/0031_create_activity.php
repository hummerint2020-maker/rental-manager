<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // The user-facing timelines of DOMAIN §18, projected from outbox events (PLAN T8.4). One row per event and
        // timeline: scope_type is unit, renter or contract and scope_id that thing's public id. event_id is the
        // outbox event's public id, so a retried delivery adds nothing and a rebuild can replace an event's rows.
        // data is a small JSON of display values; occurred_at is when the event was recorded.
        $schema->createTable('activity', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            event_id CHAR(26) NOT NULL,
            scope_type VARCHAR(16) NOT NULL,
            scope_id CHAR(26) NOT NULL,
            type VARCHAR(64) NOT NULL,
            data TEXT NOT NULL,
            occurred_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY account_event_scope (account_id, event_id, scope_type, scope_id),
            KEY account_timeline (account_id, scope_type, scope_id, occurred_at)
        ');
    }
};
