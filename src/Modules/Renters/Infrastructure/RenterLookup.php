<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Renters\Api\RenterRef;
use RentalManager\Modules\Renters\Api\RenterRegistry;

final class RenterLookup extends TenantRepository implements RenterRegistry
{
    private const COLUMNS = 'id, public_id, full_name, archived_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table
    ) {
        parent::__construct($db, $context);
    }

    public function byPublicId(string $publicId): ?RenterRef
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::ref($row);
    }

    public function byId(int $renterId): ?RenterRef
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id = %d',
            $this->table,
            $this->context->accountId,
            $renterId
        );
        return $row === null ? null : self::ref($row);
    }

    public function byIds(array $renterIds): array
    {
        $ids = array_values(array_unique(array_filter($renterIds, static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id IN ('
                . implode(', ', array_fill(0, count($ids), '%d')) . ')',
            $this->table,
            $this->context->accountId,
            ...$ids
        );
        $refs = [];
        foreach ($rows as $row) {
            $ref = self::ref($row);
            $refs[$ref->id] = $ref;
        }
        return $refs;
    }

    /** @param array<string, mixed> $row */
    private static function ref(array $row): RenterRef
    {
        return new RenterRef(
            (int) $row['id'],
            (string) $row['public_id'],
            (string) $row['full_name'],
            $row['archived_at'] !== null
        );
    }
}
