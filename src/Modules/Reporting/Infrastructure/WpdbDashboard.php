<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Reporting\Application\DashboardSource;

/**
 * The dashboard's figures, one read-only query each, every table bound to the context's account (PLAN T10.1).
 * Charge, contract and submission states are the stored values DOMAIN §6, §8, §9 and §14 name.
 */
final class WpdbDashboard implements DashboardSource
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly TablePrefix $prefix
    ) {
    }

    public function counts(LocalDate $today, LocalDate $soon, string $currency): array
    {
        $account = $this->context->accountId;
        $row = $this->db->fetchRow(
            'SELECT'
                . ' (SELECT COUNT(*) FROM %i u WHERE u.account_id = %d AND u.archived_at IS NULL) AS units_total,'
                . ' (SELECT COUNT(DISTINCT k.unit_id) FROM %i k WHERE k.account_id = %d AND k.status = %s'
                . ' AND k.start_date <= %s AND k.end_date >= %s) AS units_rented,'
                . ' (SELECT COUNT(*) FROM %i s WHERE s.account_id = %d AND s.status = %s) AS pending_submissions,'
                . ' (SELECT COUNT(*) FROM %i m WHERE m.account_id = %d AND m.status IN (%s, %s, %s))'
                . ' AS open_maintenance,'
                . ' (SELECT COUNT(*) FROM %i k WHERE k.account_id = %d AND k.status = %s AND k.start_date <= %s'
                . ' AND k.end_date >= %s AND k.end_date <= %s AND NOT EXISTS (SELECT 1 FROM %i r'
                . ' WHERE r.account_id = k.account_id AND r.renews_contract_id = k.id AND r.status <> %s))'
                . ' AS expiring,'
                . ' (SELECT COUNT(*) FROM %i k WHERE k.account_id = %d AND k.status = %s AND k.end_date < %s)'
                . ' AS expired_open,'
                . ' (SELECT COUNT(*) FROM %i c WHERE c.account_id = %d AND c.status = %s AND c.currency = %s'
                . ' AND DATE_ADD(c.due_date, INTERVAL c.grace_days DAY) < %s) AS overdue_count,'
                . ' (SELECT COALESCE(SUM(c.amount - c.paid_amount_cache), 0) FROM %i c WHERE c.account_id = %d'
                . ' AND c.status = %s AND c.currency = %s AND DATE_ADD(c.due_date, INTERVAL c.grace_days DAY) < %s)'
                . ' AS overdue_amount,'
                . ' (SELECT COALESCE(SUM(a.amount), 0) FROM %i a JOIN %i c ON c.account_id = a.account_id'
                . ' AND c.id = a.charge_id WHERE a.account_id = %d AND a.reversed_at IS NULL AND c.type = %s'
                . ' AND c.contract_id IS NOT NULL AND a.currency = %s)'
                . ' - (SELECT COALESCE(SUM(t.amount), 0) FROM %i t WHERE t.account_id = %d AND t.status = %s'
                . ' AND t.contract_id IS NOT NULL AND t.kind IN (%s, %s) AND t.currency = %s) AS held_deposits',
            $this->table('units'),
            $account,
            $this->table('contracts'),
            $account,
            'active',
            $today->value,
            $today->value,
            $this->table('payment_submissions'),
            $account,
            'pending',
            $this->table('maintenance_requests'),
            $account,
            'open',
            'assigned',
            'in_progress',
            $this->table('contracts'),
            $account,
            'active',
            $today->value,
            $today->value,
            $soon->value,
            $this->table('contracts'),
            'discarded',
            $this->table('contracts'),
            $account,
            'active',
            $today->value,
            $this->table('charges'),
            $account,
            'open',
            $currency,
            $today->value,
            $this->table('charges'),
            $account,
            'open',
            $currency,
            $today->value,
            $this->table('allocations'),
            $this->table('charges'),
            $account,
            'deposit',
            $currency,
            $this->table('transactions'),
            $account,
            'posted',
            'deposit_application',
            'refund',
            $currency
        ) ?? [];
        $int = static fn (string $key): int => (int) ($row[$key] ?? 0);
        return [
            'units_total' => $int('units_total'),
            'units_rented' => $int('units_rented'),
            'pending_submissions' => $int('pending_submissions'),
            'open_maintenance' => $int('open_maintenance'),
            'expiring' => $int('expiring'),
            'expired_open' => $int('expired_open'),
            'overdue_count' => $int('overdue_count'),
            'overdue_amount' => $int('overdue_amount'),
            'held_deposits' => $int('held_deposits'),
        ];
    }

    public function expectedByMonth(LocalDate $from, LocalDate $to, string $currency): array
    {
        return LedgerSql::expectedByMonth($this->db, $this->prefix, $this->context->accountId, $from, $to, $currency);
    }

    public function collectedByMonth(LocalDate $from, LocalDate $to, string $currency): array
    {
        return LedgerSql::collectedByMonth($this->db, $this->prefix, $this->context->accountId, $from, $to, $currency);
    }

    public function overdue(LocalDate $today, string $currency, int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT c.public_id, c.type, c.description, c.due_date, c.grace_days,'
                . ' c.amount - c.paid_amount_cache AS remaining, r.public_id AS renter_id, r.full_name,'
                . ' u.public_id AS unit_id, u.name AS unit_name'
                . ' FROM %i c JOIN %i r ON r.account_id = c.account_id AND r.id = c.renter_id'
                . ' LEFT JOIN %i u ON u.account_id = c.account_id AND u.id = c.unit_id'
                . ' WHERE c.account_id = %d AND c.status = %s AND c.currency = %s'
                . ' AND DATE_ADD(c.due_date, INTERVAL c.grace_days DAY) < %s'
                . ' ORDER BY remaining DESC, c.due_date, c.id LIMIT %d',
            $this->table('charges'),
            $this->table('renters'),
            $this->table('units'),
            $this->context->accountId,
            'open',
            $currency,
            $today->value,
            $limit
        );
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['public_id'],
            'type' => (string) $row['type'],
            'description' => $row['description'] === null ? null : (string) $row['description'],
            'due_date' => (string) $row['due_date'],
            'grace_days' => (int) $row['grace_days'],
            'remaining' => (int) $row['remaining'],
            'renter_id' => (string) $row['renter_id'],
            'renter_name' => (string) $row['full_name'],
            'unit_id' => $row['unit_id'] === null ? null : (string) $row['unit_id'],
            'unit_name' => $row['unit_name'] === null ? null : (string) $row['unit_name'],
        ], $rows);
    }

    public function expiring(LocalDate $today, LocalDate $soon, int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT k.public_id, k.end_date, r.public_id AS renter_id, r.full_name, u.public_id AS unit_id,'
                . ' u.name AS unit_name FROM %i k'
                . ' JOIN %i r ON r.account_id = k.account_id AND r.id = k.renter_id'
                . ' JOIN %i u ON u.account_id = k.account_id AND u.id = k.unit_id'
                . ' WHERE k.account_id = %d AND k.status = %s AND k.start_date <= %s AND k.end_date >= %s'
                . ' AND k.end_date <= %s AND NOT EXISTS (SELECT 1 FROM %i n WHERE n.account_id = k.account_id'
                . ' AND n.renews_contract_id = k.id AND n.status <> %s)'
                . ' ORDER BY k.end_date, k.id LIMIT %d',
            $this->table('contracts'),
            $this->table('renters'),
            $this->table('units'),
            $this->context->accountId,
            'active',
            $today->value,
            $today->value,
            $soon->value,
            $this->table('contracts'),
            'discarded',
            $limit
        );
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['public_id'],
            'end_date' => (string) $row['end_date'],
            'renter_id' => (string) $row['renter_id'],
            'renter_name' => (string) $row['full_name'],
            'unit_id' => (string) $row['unit_id'],
            'unit_name' => (string) $row['unit_name'],
        ], $rows);
    }

    public function maintenance(int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT m.public_id, m.title, m.status, m.created_at, u.public_id AS unit_id, u.name AS unit_name'
                . ' FROM %i m JOIN %i u ON u.account_id = m.account_id AND u.id = m.unit_id'
                . ' WHERE m.account_id = %d AND m.status IN (%s, %s, %s) ORDER BY m.id LIMIT %d',
            $this->table('maintenance_requests'),
            $this->table('units'),
            $this->context->accountId,
            'open',
            'assigned',
            'in_progress',
            $limit
        );
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['public_id'],
            'title' => (string) $row['title'],
            'status' => (string) $row['status'],
            'created_at' => str_replace(' ', 'T', (string) $row['created_at']) . 'Z',
            'unit_id' => (string) $row['unit_id'],
            'unit_name' => (string) $row['unit_name'],
        ], $rows);
    }

    private function table(string $name): string
    {
        return $this->prefix->table($name);
    }
}
