<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure\CrossAccount;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\CrossAccount;

/** Which accounts have pending documents to purge. Returns account ids only, never document data. */
final class WpdbStaleDocumentAccounts implements CrossAccount
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    /** @return list<int> */
    public function accounts(DateTimeImmutable $before, int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT account_id FROM %i WHERE status = %s AND created_at < %s ORDER BY account_id LIMIT %d',
            $this->table,
            'pending',
            $before->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $limit
        );
        return array_map(static fn (array $row): int => (int) $row['account_id'], $rows);
    }
}
