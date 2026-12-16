<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Time\LocalDate;

/** Which daily jobs already ran for an account on its local day (rm_job_runs). */
final class JobRuns
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    /** @return list<string> job keys */
    public function done(int $accountId, LocalDate $day): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['job'],
            $this->db->fetchAll(
                'SELECT job FROM %i WHERE account_id = %d AND run_on = %s',
                $this->table,
                $accountId,
                $day->value
            )
        );
    }

    public function mark(int $accountId, string $job, LocalDate $day, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO %i (account_id, job, run_on, created_at) VALUES (%d, %s, %s, %s) '
                . 'ON DUPLICATE KEY UPDATE id = id',
            $this->table,
            $accountId,
            $job,
            $day->value,
            $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')
        );
    }

    /** Drops markers older than $before for the account, so the table stays small. */
    public function forget(int $accountId, LocalDate $before): void
    {
        $this->db->execute(
            'DELETE FROM %i WHERE account_id = %d AND run_on < %s',
            $this->table,
            $accountId,
            $before->value
        );
    }
}
