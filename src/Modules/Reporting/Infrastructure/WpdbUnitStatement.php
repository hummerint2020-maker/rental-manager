<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Reporting\Application\UnitStatementSource;

/** One unit's statement rows, read-only, every table bound to the context's account (PLAN T10.3). */
final class WpdbUnitStatement implements UnitStatementSource
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly TablePrefix $prefix
    ) {
    }

    public function unit(string $publicId): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT id, public_id, name FROM %i WHERE account_id = %d AND public_id = %s',
            $this->prefix->table('units'),
            $this->context->accountId,
            $publicId
        );
        return $row === null
            ? null
            : ['id' => (int) $row['id'], 'public_id' => (string) $row['public_id'], 'name' => (string) $row['name']];
    }

    public function expectedByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array
    {
        $account = $this->context->accountId;
        return LedgerSql::expectedByMonth($this->db, $this->prefix, $account, $from, $to, $currency, $unitId);
    }

    public function collectedByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array
    {
        $account = $this->context->accountId;
        return LedgerSql::collectedByMonth($this->db, $this->prefix, $account, $from, $to, $currency, $unitId);
    }

    public function expensesByMonth(int $unitId, LocalDate $from, LocalDate $to, string $currency): array
    {
        $rows = $this->db->fetchAll(
            'SELECT SUBSTRING(e.spent_on, 1, 7) AS month, SUM(e.amount) AS amount FROM %i e'
                . ' WHERE e.account_id = %d AND e.unit_id = %d AND e.deleted_at IS NULL AND e.currency = %s'
                . ' AND e.spent_on >= %s AND e.spent_on <= %s GROUP BY SUBSTRING(e.spent_on, 1, 7)',
            $this->prefix->table('expenses'),
            $this->context->accountId,
            $unitId,
            $currency,
            $from->value,
            $to->value
        );
        $months = [];
        foreach ($rows as $row) {
            $months[(string) $row['month']] = (int) $row['amount'];
        }
        return $months;
    }

    public function lettings(int $unitId, LocalDate $from, LocalDate $to): array
    {
        $rows = $this->db->fetchAll(
            'SELECT k.start_date, COALESCE(k.termination_date, k.end_date) AS end_date FROM %i k'
                . ' WHERE k.account_id = %d AND k.unit_id = %d AND k.status IN (%s, %s, %s)'
                . ' AND k.start_date <= %s AND COALESCE(k.termination_date, k.end_date) >= %s ORDER BY k.start_date',
            $this->prefix->table('contracts'),
            $this->context->accountId,
            $unitId,
            'active',
            'ended',
            'terminated',
            $to->value,
            $from->value
        );
        return array_map(static fn (array $row): array => [
            'start' => (string) $row['start_date'],
            'end' => (string) $row['end_date'],
        ], $rows);
    }
}
