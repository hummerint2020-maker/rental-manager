<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure\CrossAccount;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Backup\AccountIds;
use RentalManager\Kernel\Jobs\ActiveAccounts;
use RentalManager\Kernel\Tenancy\AccountPublicIds;
use RentalManager\Kernel\Tenancy\CrossAccount;
use RuntimeException;
use RentalManager\Modules\Platform\Application\AccountDirectory;
use RentalManager\Modules\Platform\Domain\AccountSummary;

/** rm_accounts is a platform table without account_id; reads here never return tenant data. */
final class WpdbAccountDirectory implements AccountDirectory, AccountIds, AccountPublicIds, ActiveAccounts, CrossAccount
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    public function find(int $id): ?AccountSummary
    {
        return $this->summary($this->db->fetchRow(
            'SELECT id, public_id, name, admin_status FROM %i WHERE id = %d',
            $this->table,
            $id
        ));
    }

    public function findByPublicId(string $publicId): ?AccountSummary
    {
        return $this->summary($this->db->fetchRow(
            'SELECT id, public_id, name, admin_status FROM %i WHERE public_id = %s',
            $this->table,
            $publicId
        ));
    }

    public function findMany(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = $this->db->fetchAll(
                'SELECT id, public_id, name, admin_status FROM %i WHERE id IN ('
                    . implode(', ', array_fill(0, count($chunk), '%d')) . ')',
                $this->table,
                ...$chunk
            );
            foreach ($rows as $row) {
                $summary = $this->summary($row);
                if ($summary !== null) {
                    $found[$summary->id] = $summary;
                }
            }
        }
        return $found;
    }

    public function after(int $afterId, int $limit): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->db->fetchAll(
                "SELECT id FROM %i WHERE admin_status = 'active' AND id > %d ORDER BY id LIMIT %d",
                $this->table,
                $afterId,
                $limit
            )
        );
    }

    public function anyAfter(int $afterId, int $limit): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['id'],
            $this->db->fetchAll('SELECT id FROM %i WHERE id > %d ORDER BY id LIMIT %d', $this->table, $afterId, $limit)
        );
    }

    public function publicId(int $accountId): string
    {
        return $this->find($accountId)?->publicId ?? throw new RuntimeException('Unknown account.');
    }

    /** @param array<string, mixed>|null $row */
    private function summary(?array $row): ?AccountSummary
    {
        if ($row === null) {
            return null;
        }
        return new AccountSummary(
            (int) $row['id'],
            (string) $row['public_id'],
            (string) $row['name'],
            (string) $row['admin_status']
        );
    }
}
