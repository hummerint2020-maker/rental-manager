<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // Control-plane counters keyed by a hash of route and caller; not tenant data.
        $schema->createTable('rate_limits', '
            bucket CHAR(64) NOT NULL,
            window_start INT UNSIGNED NOT NULL,
            hits INT UNSIGNED NOT NULL,
            PRIMARY KEY (bucket, window_start),
            KEY window_start (window_start)
        ');
    }
};
