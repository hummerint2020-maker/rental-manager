<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Units\Api\UnitRef;
use RentalManager\Modules\Units\Api\UnitRegistry;

final class UnitLookup extends TenantRepository implements UnitRegistry
{
    private const COLUMNS = 'id, public_id, name, archived_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table
    ) {
        parent::__construct($db, $context);
    }

    public function byPublicId(string $publicId): ?UnitRef
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::ref($row);
    }

    public function lock(int $unitId): ?UnitRef
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id = %d FOR UPDATE',
            $this->table,
            $this->context->accountId,
            $unitId
        );
        return $row === null ? null : self::ref($row);
    }

    public function byIds(array $unitIds): array
    {
        $ids = array_values(array_unique(array_filter($unitIds, static fn (int $id): bool => $id > 0)));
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
    private static function ref(array $row): UnitRef
    {
        return new UnitRef(
            (int) $row['id'],
            (string) $row['public_id'],
            (string) $row['name'],
            $row['archived_at'] !== null
        );
    }
}
