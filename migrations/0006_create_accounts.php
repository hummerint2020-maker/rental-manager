<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

/** Platform control-plane table: the row id is the account id every tenant table carries. */
return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->createTable('accounts', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            public_id CHAR(26) NOT NULL,
            name VARCHAR(190) NOT NULL,
            admin_status VARCHAR(16) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY public_identity (public_id),
            KEY admin_status (admin_status)
        ');
    }
};
