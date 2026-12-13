<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('login_identifiers', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            type VARCHAR(8) NOT NULL,
            value VARCHAR(190) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY value_identity (value),
            KEY user_type (user_id, type)
        ');
    }
};
