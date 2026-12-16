<?php

declare(strict_types=1);

use RentalManager\Kernel\Migrations\Migration;
use RentalManager\Kernel\Migrations\Schema;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        // One row per account, daily job and account-local day the job finished (PLAN T8.3), so a job runs once a
        // day per account. Rows older than two weeks are dropped by the scheduler.
        $schema->createTable('job_runs', '
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            account_id BIGINT UNSIGNED NOT NULL,
            job VARCHAR(64) NOT NULL,
            run_on DATE NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY account_job_day (account_id, job, run_on),
            KEY account_day (account_id, run_on)
        ');
    }
};
