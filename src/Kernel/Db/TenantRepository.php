<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Db;

use RentalManager\Kernel\Tenancy\AccountContext;

abstract class TenantRepository
{
    public function __construct(private readonly Connection $connection, protected readonly AccountContext $context)
    {
    }

    /**
     * @param array<string, int|string> $where
     * @return list<array<string, mixed>>
     */
    final protected function select(string $table, array $where = []): array
    {
        [$sql, $params] = (new TenantQuery($table, $this->context))->select($where);
        return $this->connection->fetchAll($sql, ...$params);
    }

    /** @param array<string, int|string|null> $columns */
    final protected function insert(string $table, array $columns): int
    {
        [$sql, $params] = (new TenantQuery($table, $this->context))->insert($columns);
        return $this->connection->execute($sql, ...$params);
    }

    /** @param array<string, int|string|null> $columns */
    final protected function update(string $table, array $columns, int $id): int
    {
        [$sql, $params] = (new TenantQuery($table, $this->context))->update($columns, $id);
        return $this->connection->execute($sql, ...$params);
    }
}
