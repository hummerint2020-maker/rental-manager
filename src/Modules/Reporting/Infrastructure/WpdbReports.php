<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Reporting\Application\ReportSource;

/** The MVP reports' rows, read-only, every table bound to the context's account (PLAN T10.2). */
final class WpdbReports implements ReportSource
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly TablePrefix $prefix
    ) {
    }

    public function renterId(string $publicId): ?int
    {
        $id = $this->db->fetchValue(
            'SELECT id FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table('renters'),
            $this->context->accountId,
            $publicId
        );
        return $id === null ? null : (int) $id;
    }

    public function unitId(string $publicId): ?int
    {
        $id = $this->db->fetchValue(
            'SELECT id FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table('units'),
            $this->context->accountId,
            $publicId
        );
        return $id === null ? null : (int) $id;
    }

    public function overdue(LocalDate $today, string $currency, ?int $renterId, ?int $unitId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT c.public_id, c.type, c.description, c.due_date, c.grace_days, c.amount,'
                . ' c.amount - c.paid_amount_cache AS remaining, r.public_id AS renter_id, r.full_name,'
                . ' u.public_id AS unit_id, u.name AS unit_name'
                . ' FROM %i c JOIN %i r ON r.account_id = c.account_id AND r.id = c.renter_id'
                . ' LEFT JOIN %i u ON u.account_id = c.account_id AND u.id = c.unit_id'
                . ' WHERE c.account_id = %d AND c.status = %s AND c.currency = %s'
                . ' AND DATE_ADD(c.due_date, INTERVAL c.grace_days DAY) < %s'
                . ($renterId === null ? '' : ' AND c.renter_id = %d')
                . ($unitId === null ? '' : ' AND c.unit_id = %d')
                . ' ORDER BY DATE_ADD(c.due_date, INTERVAL c.grace_days DAY), c.id',
            $this->table('charges'),
            $this->table('renters'),
            $this->table('units'),
            $this->context->accountId,
            'open',
            $currency,
            $today->value,
            ...array_values(array_filter([$renterId, $unitId], static fn (?int $id): bool => $id !== null))
        );
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['public_id'],
            'type' => (string) $row['type'],
            'description' => $row['description'] === null ? null : (string) $row['description'],
            'due_date' => (string) $row['due_date'],
            'grace_days' => (int) $row['grace_days'],
            'amount' => (int) $row['amount'],
            'remaining' => (int) $row['remaining'],
            'renter_id' => (string) $row['renter_id'],
            'renter_name' => (string) $row['full_name'],
            'unit_id' => $row['unit_id'] === null ? null : (string) $row['unit_id'],
            'unit_name' => $row['unit_name'] === null ? null : (string) $row['unit_name'],
        ], $rows);
    }

    public function expectedByMonth(LocalDate $from, LocalDate $to, string $currency): array
    {
        return LedgerSql::expectedByMonth($this->db, $this->prefix, $this->context->accountId, $from, $to, $currency);
    }

    public function collectedByMonth(LocalDate $from, LocalDate $to, string $currency): array
    {
        return LedgerSql::collectedByMonth($this->db, $this->prefix, $this->context->accountId, $from, $to, $currency);
    }

    public function receipts(LocalDate $from, LocalDate $to, string $currency, ?string $status, ?int $renterId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.public_id, p.receipt_number, p.status, p.received_on, p.amount, p.voided_at, p.void_reason,'
                . ' r.public_id AS renter_id, r.full_name'
                . ' FROM %i p JOIN %i r ON r.account_id = p.account_id AND r.id = p.renter_id'
                . ' WHERE p.account_id = %d AND p.currency = %s AND p.received_on >= %s AND p.received_on <= %s'
                . ($status === null ? '' : ' AND p.status = %s')
                . ($renterId === null ? '' : ' AND p.renter_id = %d')
                . ' ORDER BY p.received_on, p.id',
            $this->table('receipts'),
            $this->table('renters'),
            $this->context->accountId,
            $currency,
            $from->value,
            $to->value,
            ...array_values(array_filter([$status, $renterId], static fn (string|int|null $v): bool => $v !== null))
        );
        return array_map(static fn (array $row): array => [
            'id' => (string) $row['public_id'],
            'number' => (string) $row['receipt_number'],
            'status' => (string) $row['status'],
            'received_on' => (string) $row['received_on'],
            'amount' => (int) $row['amount'],
            'voided_at' => $row['voided_at'] === null ? null : str_replace(' ', 'T', (string) $row['voided_at']) . 'Z',
            'void_reason' => $row['void_reason'] === null ? null : (string) $row['void_reason'],
            'renter_id' => (string) $row['renter_id'],
            'renter_name' => (string) $row['full_name'],
        ], $rows);
    }

    public function depositBalances(string $currency): array
    {
        $paid = $this->db->fetchAll(
            'SELECT c.contract_id, SUM(a.amount) AS amount FROM %i c'
                . ' JOIN %i a ON a.account_id = c.account_id AND a.charge_id = c.id AND a.reversed_at IS NULL'
                . ' WHERE c.account_id = %d AND c.type = %s AND c.contract_id IS NOT NULL AND c.currency = %s'
                . ' GROUP BY c.contract_id',
            $this->table('charges'),
            $this->table('allocations'),
            $this->context->accountId,
            'deposit',
            $currency
        );
        $drawn = $this->db->fetchAll(
            'SELECT t.contract_id, SUM(t.amount) AS amount FROM %i t WHERE t.account_id = %d AND t.status = %s'
                . ' AND t.contract_id IS NOT NULL AND t.kind IN (%s, %s) AND t.currency = %s GROUP BY t.contract_id',
            $this->table('transactions'),
            $this->context->accountId,
            'posted',
            'deposit_application',
            'refund',
            $currency
        );
        $balances = [];
        foreach ($paid as $row) {
            $balances[(int) $row['contract_id']] = (int) $row['amount'];
        }
        foreach ($drawn as $row) {
            $id = (int) $row['contract_id'];
            $balances[$id] = ($balances[$id] ?? 0) - (int) $row['amount'];
        }
        ksort($balances);
        return $balances;
    }

    public function depositTransfers(): array
    {
        $moves = [];
        foreach (
            $this->db->fetchAll(
                'SELECT from_contract_id, to_contract_id FROM %i WHERE account_id = %d',
                $this->table('deposit_transfers'),
                $this->context->accountId
            ) as $row
        ) {
            $moves[(int) $row['from_contract_id']] = (int) $row['to_contract_id'];
        }
        return $moves;
    }

    public function contracts(array $contractIds): array
    {
        $contractIds = array_values(array_unique($contractIds));
        if ($contractIds === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT k.id, k.public_id, k.status, k.start_date, k.end_date, k.termination_date,'
                . ' r.public_id AS renter_id, r.full_name, u.public_id AS unit_id, u.name AS unit_name,'
                . ' s.public_id AS settlement_id, s.status AS settlement_status'
                . ' FROM %i k JOIN %i r ON r.account_id = k.account_id AND r.id = k.renter_id'
                . ' JOIN %i u ON u.account_id = k.account_id AND u.id = k.unit_id'
                . ' LEFT JOIN %i s ON s.account_id = k.account_id AND s.open_contract_id = k.id'
                . ' WHERE k.account_id = %d AND k.id IN (' . implode(', ', array_fill(0, count($contractIds), '%d'))
                . ')',
            $this->table('contracts'),
            $this->table('renters'),
            $this->table('units'),
            $this->table('deposit_settlements'),
            $this->context->accountId,
            ...$contractIds
        );
        $found = [];
        foreach ($rows as $row) {
            $found[(int) $row['id']] = [
                'id' => (string) $row['public_id'],
                'status' => (string) $row['status'],
                'start_date' => (string) $row['start_date'],
                'end_date' => (string) $row['end_date'],
                'termination_date' => $row['termination_date'] === null ? null : (string) $row['termination_date'],
                'renter_id' => (string) $row['renter_id'],
                'renter_name' => (string) $row['full_name'],
                'unit_id' => (string) $row['unit_id'],
                'unit_name' => (string) $row['unit_name'],
                'settlement_id' => $row['settlement_id'] === null ? null : (string) $row['settlement_id'],
                'settlement_status' => $row['settlement_status'] === null ? null : (string) $row['settlement_status'],
            ];
        }
        return $found;
    }

    private function table(string $name): string
    {
        return $this->prefix->table($name);
    }
}
