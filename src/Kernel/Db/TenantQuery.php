<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Db;

use InvalidArgumentException;
use LogicException;
use RentalManager\Kernel\Tenancy\AccountContext;

/** Constructs prepared query templates for exactly one account and one trusted repository table. */
final class TenantQuery
{
    public function __construct(private readonly string $table, private readonly AccountContext $context)
    {
        if (!preg_match('/^[A-Za-z0-9_]*rm_[a-z][a-z0-9_]*$/D', $table) || strlen($table) > 64) {
            throw new InvalidArgumentException('Expected a prefixed Rental Manager table name.');
        }
    }

    /**
     * @param array<string, int|string|null> $where
     * @return array{string, list<int|string>}
     */
    public function select(array $where = []): array
    {
        [$predicates, $params] = $this->assignments($where, false);
        $conditions = array_merge(['account_id = %d'], $predicates);
        return ['SELECT * FROM %i WHERE ' . implode(' AND ', $conditions),
            array_merge([$this->table, $this->context->accountId], $params)];
    }

    /**
     * @param array<string, int|string|null> $columns
     * @return array{string, list<int|string>}
     */
    public function insert(array $columns): array
    {
        // MySQL's INSERT ... SET lets inserts and updates share identical column bindings.
        [$assignments, $params] = $this->assignments($columns, true);
        array_unshift($assignments, 'account_id = %d');
        return ['INSERT INTO %i SET ' . implode(', ', $assignments),
            array_merge([$this->table, $this->context->accountId], $params)];
    }

    /**
     * @param array<string, int|string|null> $columns
     * @return array{string, list<int|string>}
     */
    public function update(array $columns, int $id): array
    {
        if ($columns === [] || $id <= 0) {
            throw new InvalidArgumentException('Update requires columns and a positive row id.');
        }
        [$assignments, $params] = $this->assignments($columns, true);
        return ['UPDATE %i SET ' . implode(', ', $assignments) . ' WHERE account_id = %d AND id = %d',
            array_merge([$this->table], $params, [$this->context->accountId, $id])];
    }

    /**
     * @param array<string, mixed> $columns
     * @return array{list<string>, list<int|string>}
     */
    private function assignments(array $columns, bool $write): array
    {
        $fragments = [];
        $params = [];
        foreach ($columns as $column => $value) {
            if (!is_string($column) || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $column)) {
                throw new InvalidArgumentException('Invalid column name.');
            }
            if ($column === 'account_id' || ($write && $column === 'id')) {
                throw new LogicException('Row and account identities cannot be assigned by callers.');
            }
            $params[] = $column;
            if ($value === null && $write) {
                $fragments[] = '%i = NULL';
            } else {
                if (!is_int($value) && !is_string($value)) {
                    throw new InvalidArgumentException('Expected an integer or string for this column.');
                }
                $fragments[] = is_int($value) ? '%i = %d' : '%i = %s';
                $params[] = $value;
            }
        }
        return [$fragments, $params];
    }
}
