<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Expenses\Application\ExpenseStore;
use RentalManager\Modules\Expenses\Domain\Expense;
use RentalManager\Modules\Expenses\Domain\ExpenseCategory;
use RentalManager\Modules\Expenses\Domain\ExpenseDetails;
use RentalManager\Modules\Expenses\Domain\ExpenseFilter;
use RentalManager\Modules\Expenses\Domain\ExpenseMethod;
use RentalManager\Modules\Expenses\Domain\Responsibility;
use RuntimeException;

final class WpdbExpenses extends TenantRepository implements ExpenseStore
{
    private const COLUMNS = 'id, public_id, unit_id, spent_on, category, amount, currency, supplier, method, note, '
        . 'responsibility, charge_id, archived_at, created_by, created_at, updated_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(ExpenseDetails $details, ?int $chargeId, ?int $createdBy, DateTimeImmutable $now): Expense
    {
        $publicId = $this->ids->generate();
        $stamp = self::time($now);
        $this->insert($this->table, ['public_id' => $publicId] + self::columns($details) + [
            'charge_id' => $chargeId,
            'created_by' => $createdBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return $this->find($publicId) ?? throw new RuntimeException('The new expense could not be read back.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?Expense
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s AND deleted_at IS NULL'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::expense($row);
    }

    public function findById(int $id): ?Expense
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND id = %d AND deleted_at IS NULL',
            $this->table,
            $this->context->accountId,
            $id
        );
        return $row === null ? null : self::expense($row);
    }

    public function save(Expense $expense, DateTimeImmutable $now): void
    {
        $archived = $expense->archivedAt();
        $this->write($expense, self::columns($expense->details()) + [
            'charge_id' => $expense->chargeId(),
            'archived_at' => $archived === null ? null : self::time($archived),
            'updated_at' => self::time($now),
        ]);
    }

    public function delete(Expense $expense, DateTimeImmutable $now): void
    {
        $this->write($expense, ['deleted_at' => self::time($now), 'updated_at' => self::time($now)]);
    }

    public function search(ExpenseFilter $filter, int $offset, int $limit): array
    {
        $where = ' WHERE account_id = %d AND deleted_at IS NULL AND archived_at IS '
            . ($filter->archived ? 'NOT NULL' : 'NULL');
        $params = [$this->table, $this->context->accountId];
        if ($filter->unitId !== null) {
            $where .= ' AND unit_id = %d';
            $params[] = $filter->unitId;
        }
        if ($filter->category !== null) {
            $where .= ' AND category = %s';
            $params[] = $filter->category;
        }
        if ($filter->responsibility !== null) {
            $where .= ' AND responsibility = %s';
            $params[] = $filter->responsibility;
        }
        if ($filter->from !== null) {
            $where .= ' AND spent_on >= %s';
            $params[] = $filter->from->value;
        }
        if ($filter->to !== null) {
            $where .= ' AND spent_on <= %s';
            $params[] = $filter->to->value;
        }
        $totals = $this->db->fetchRow(
            'SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS s FROM %i' . $where,
            ...$params
        );
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i' . $where . ' ORDER BY spent_on DESC, id DESC LIMIT %d OFFSET %d',
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::expense(...), $rows), (int) ($totals['n'] ?? 0), (int) ($totals['s'] ?? 0)];
    }

    /** @param array<string, int|string|null> $columns */
    private function write(Expense $expense, array $columns): void
    {
        if ($this->update($this->table, $columns, $expense->id) !== 1) {
            throw new RuntimeException('The expense could not be saved.');
        }
    }

    /** @return array<string, int|string|null> */
    private static function columns(ExpenseDetails $details): array
    {
        return [
            'unit_id' => $details->unitId,
            'spent_on' => $details->spentOn->value,
            'category' => $details->category->value,
            'amount' => $details->amount->amount,
            'currency' => $details->amount->currency,
            'supplier' => $details->supplier,
            'method' => $details->method?->value,
            'note' => $details->note,
            'responsibility' => $details->responsibility->value,
        ];
    }

    /** @param array<string, mixed> $row */
    private static function expense(array $row): Expense
    {
        $utc = new DateTimeZone('UTC');
        return new Expense(
            (int) $row['id'],
            (string) $row['public_id'],
            new ExpenseDetails(
                (int) $row['unit_id'],
                new LocalDate((string) $row['spent_on']),
                ExpenseCategory::from((string) $row['category']),
                new Money((int) $row['amount'], (string) $row['currency']),
                $row['supplier'] === null ? null : (string) $row['supplier'],
                $row['method'] === null ? null : ExpenseMethod::from((string) $row['method']),
                $row['note'] === null ? null : (string) $row['note'],
                Responsibility::from((string) $row['responsibility'])
            ),
            $row['charge_id'] === null ? null : (int) $row['charge_id'],
            $row['archived_at'] === null ? null : new DateTimeImmutable((string) $row['archived_at'], $utc),
            $row['created_by'] === null ? null : (int) $row['created_by'],
            new DateTimeImmutable((string) $row['created_at'], $utc),
            new DateTimeImmutable((string) $row['updated_at'], $utc)
        );
    }

    private static function time(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
