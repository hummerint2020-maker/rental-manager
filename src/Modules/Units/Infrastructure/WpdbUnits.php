<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Units\Domain\UnitFilter;
use RentalManager\Modules\Units\Application\UnitStore;
use RentalManager\Modules\Units\Domain\Unit;
use RentalManager\Modules\Units\Domain\UnitDetails;
use RuntimeException;

final class WpdbUnits extends TenantRepository implements UnitStore
{
    private const COLUMNS = 'id, public_id, name, type, availability_flag, address, notes, archived_at, created_at, '
        . 'updated_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(UnitDetails $details, DateTimeImmutable $now): Unit
    {
        $publicId = $this->ids->generate();
        $stamp = self::time($now);
        $this->insert($this->table, ['public_id' => $publicId] + $details->toArray() + [
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        $unit = $this->find($publicId);
        if ($unit === null) {
            throw new RuntimeException('The new unit could not be read back.');
        }
        return $unit;
    }

    public function find(string $publicId, bool $forUpdate = false): ?Unit
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::unit($row);
    }

    public function change(Unit $unit, UnitDetails $details, DateTimeImmutable $now): void
    {
        $this->write($unit, $details->toArray() + ['updated_at' => self::time($now)]);
    }

    public function setArchivedAt(Unit $unit, ?DateTimeImmutable $archivedAt, DateTimeImmutable $now): void
    {
        $this->write($unit, [
            'archived_at' => $archivedAt === null ? null : self::time($archivedAt),
            'updated_at' => self::time($now),
        ]);
    }

    public function countActive(): int
    {
        // A shared lock reads the latest committed rows, whatever snapshot the transaction already holds.
        return (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND archived_at IS NULL LOCK IN SHARE MODE',
            $this->table,
            $this->context->accountId
        );
    }

    public function search(UnitFilter $filter, ?array $onlyIds, array $excludeIds, int $offset, int $limit): array
    {
        if ($onlyIds === []) {
            return [[], 0];
        }
        $where = ' WHERE account_id = %d AND archived_at IS ' . ($filter->archived ? 'NOT NULL' : 'NULL');
        $params = [$this->table, $this->context->accountId];
        if ($filter->type !== null) {
            $where .= ' AND type = %s';
            $params[] = $filter->type;
        }
        if ($filter->flag !== null) {
            $where .= ' AND availability_flag = %s';
            $params[] = $filter->flag;
        }
        if ($filter->search !== null) {
            $where .= ' AND name LIKE %s';
            $params[] = '%' . addcslashes($filter->search, '\\%_') . '%';
        }
        if ($onlyIds !== null) {
            $where .= ' AND id IN (' . implode(', ', array_fill(0, count($onlyIds), '%d')) . ')';
            array_push($params, ...$onlyIds);
        }
        if ($excludeIds !== []) {
            $where .= ' AND id NOT IN (' . implode(', ', array_fill(0, count($excludeIds), '%d')) . ')';
            array_push($params, ...$excludeIds);
        }
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM %i' . $where, ...$params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i' . $where . ' ORDER BY name, id LIMIT %d OFFSET %d',
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::unit(...), $rows), $total];
    }

    /** @param array<string, int|string|null> $columns */
    private function write(Unit $unit, array $columns): void
    {
        if ($this->update($this->table, $columns, $unit->id) !== 1) {
            throw new RuntimeException('The unit could not be saved.');
        }
    }

    /** @param array<string, mixed> $row */
    private static function unit(array $row): Unit
    {
        $utc = new DateTimeZone('UTC');
        return new Unit(
            (int) $row['id'],
            (string) $row['public_id'],
            new UnitDetails(
                (string) $row['name'],
                (string) $row['type'],
                (string) $row['availability_flag'],
                $row['address'] === null ? null : (string) $row['address'],
                $row['notes'] === null ? null : (string) $row['notes']
            ),
            $row['archived_at'] === null ? null : new DateTimeImmutable((string) $row['archived_at'], $utc),
            new DateTimeImmutable((string) $row['created_at'], $utc),
            new DateTimeImmutable((string) $row['updated_at'], $utc)
        );
    }

    private static function time(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
