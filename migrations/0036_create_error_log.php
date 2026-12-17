<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // Server errors (PLAN T11.4): REST requests that answered 5xx and PHP errors raised in the plugin's own files,
        // each with the request id the client saw. Control-plane data for System Health, not tenant data; rows older
        // than 30 days are dropped as new ones arrive.
        $schema->createTable('error_log', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            occurred_at DATETIME NOT NULL,
            source VARCHAR(8) NOT NULL,
            level VARCHAR(16) NOT NULL,
            request_id VARCHAR(64) NULL,
            method VARCHAR(8) NULL,
            route VARCHAR(191) NULL,
            status SMALLINT UNSIGNED NULL,
            account_id BIGINT UNSIGNED NULL,
            error_class VARCHAR(191) NOT NULL,
            message VARCHAR(1000) NOT NULL,
            file VARCHAR(255) NULL,
            line INT UNSIGNED NULL,
            KEY occurred (occurred_at),
            KEY request (request_id)
        ');
    }
};
