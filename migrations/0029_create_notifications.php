<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // One in-app notification for one user (DOMAIN §19, §20). dedupe_key is type, entity and the account-local
        // date, so an event delivered twice, or repeated the same day, makes one row. entity_id is the public id
        // of what it is about; data is a small JSON of display values (an amount, a title). emailed_at is when the
        // email channel sent it, for the notifications that also go by email.
        $schema->createTable('notifications', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            account_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            type VARCHAR(64) NOT NULL,
            entity_type VARCHAR(32) NOT NULL,
            entity_id VARCHAR(26) NOT NULL,
            dedupe_key VARCHAR(120) NOT NULL,
            data TEXT NOT NULL,
            read_at DATETIME NULL,
            emailed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_id (public_id),
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY account_user_dedupe (account_id, user_id, dedupe_key),
            KEY user_unread (user_id, account_id, read_at, created_at)
        ');
        // A member's email choices in one account (PLAN T8.1: in-app is always on). email is JSON of booleans
        // keyed by the email kinds the member's role can get; a missing key means on.
        $schema->createTable('notification_preferences', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            email TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY account_identity (account_id, id),
            UNIQUE KEY account_user (account_id, user_id)
        ');
    }
};
