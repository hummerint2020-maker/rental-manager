<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Modules\Platform\Application\AccountAdminStore;

final class WpdbAccountAdminStore implements AccountAdminStore
{
    private const SELECT = 'SELECT a.id, a.public_id, a.name, a.admin_status, a.created_at, p.code AS plan_code, '
        . 'p.name AS plan_name, v.version AS plan_version, s.status, s.trial_ends_at, s.current_period_end '
        . 'FROM %i a LEFT JOIN %i s ON s.account_id = a.id LEFT JOIN %i v ON v.id = s.plan_version_id '
        . 'LEFT JOIN %i p ON p.id = v.plan_id';

    public function __construct(private readonly Connection $db, private readonly TablePrefix $prefix)
    {
    }

    public function search(array $filters, int $page, int $perPage): array
    {
        $where = [];
        $params = [];
        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $where[] = '(a.name LIKE %s OR a.public_id = %s)';
            $params[] = '%' . addcslashes($q, '\\%_') . '%';
            $params[] = strtoupper($q);
        }
        foreach (['admin_status' => 'a.admin_status', 'plan' => 'p.code', 'status' => 's.status'] as $key => $column) {
            $value = $filters[$key] ?? '';
            if ($value !== '') {
                $where[] = $column . ' = %s';
                $params[] = $value;
            }
        }
        $condition = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $tables = $this->tables();
        $total = (int) $this->db->fetchValue(
            'SELECT COUNT(*) FROM %i a LEFT JOIN %i s ON s.account_id = a.id '
                . 'LEFT JOIN %i v ON v.id = s.plan_version_id LEFT JOIN %i p ON p.id = v.plan_id' . $condition,
            ...$tables,
            ...$params
        );
        $rows = $this->db->fetchAll(
            self::SELECT . $condition . ' ORDER BY a.id DESC LIMIT %d OFFSET %d',
            ...$tables,
            ...$params,
            ...[max(1, $perPage), max(0, $page - 1) * max(1, $perPage)]
        );
        return ['rows' => array_map(self::row(...), $rows), 'total' => $total];
    }

    public function find(string $publicId): ?array
    {
        $row = $this->db->fetchRow(self::SELECT . ' WHERE a.public_id = %s', ...[...$this->tables(), $publicId]);
        return $row === null ? null : self::row($row);
    }

    public function byId(int $accountId): ?array
    {
        $row = $this->db->fetchRow(self::SELECT . ' WHERE a.id = %d', ...[...$this->tables(), $accountId]);
        return $row === null ? null : self::row($row);
    }

    public function plans(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT p.code, p.name, v.id AS version_id, v.version FROM %i p JOIN %i v ON v.plan_id = p.id '
                . 'WHERE v.version = (SELECT MAX(w.version) FROM %i w WHERE w.plan_id = p.id) ORDER BY p.id',
            $this->prefix->table('plans'),
            $this->prefix->table('plan_versions'),
            $this->prefix->table('plan_versions')
        );
        return array_map(static fn (array $row): array => [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'version_id' => (int) $row['version_id'],
            'version' => (int) $row['version'],
        ], $rows);
    }

    public function setAdminStatus(int $accountId, string $status, string $now): void
    {
        $this->db->execute(
            'UPDATE %i SET admin_status = %s, updated_at = %s WHERE id = %d',
            $this->prefix->table('accounts'),
            $status,
            $now,
            $accountId
        );
    }

    public function extend(int $accountId, string $periodEnd, string $now): void
    {
        $this->db->execute(
            "UPDATE %i SET status = 'active', trial_ends_at = NULL, current_period_end = %s, updated_at = %s "
                . 'WHERE account_id = %d',
            $this->prefix->table('subscriptions'),
            $periodEnd,
            $now,
            $accountId
        );
    }

    public function changePlan(int $accountId, int $planVersionId, string $now): void
    {
        $this->db->execute(
            'UPDATE %i SET plan_version_id = %d, updated_at = %s WHERE account_id = %d',
            $this->prefix->table('subscriptions'),
            $planVersionId,
            $now,
            $accountId
        );
    }

    public function overrides(int $accountId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, entitlement_key, value, reason, granted_by, expires_at, revoked_at, created_at FROM %i '
                . 'WHERE account_id = %d ORDER BY id DESC',
            $this->prefix->table('account_overrides'),
            $accountId
        );
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'key' => (string) $row['entitlement_key'],
            'value' => (int) $row['value'],
            'reason' => (string) $row['reason'],
            'granted_by' => (int) $row['granted_by'],
            'expires_at' => $row['expires_at'] === null ? null : (string) $row['expires_at'],
            'revoked_at' => $row['revoked_at'] === null ? null : (string) $row['revoked_at'],
            'created_at' => (string) $row['created_at'],
        ], $rows);
    }

    public function addOverride(
        int $accountId,
        string $key,
        int $value,
        string $reason,
        int $grantedBy,
        ?string $expiresAt,
        string $now
    ): int {
        $table = $this->prefix->table('account_overrides');
        if ($expiresAt === null) {
            $this->db->execute(
                'INSERT INTO %i (account_id, entitlement_key, value, reason, granted_by, created_at, updated_at) '
                    . 'VALUES (%d, %s, %d, %s, %d, %s, %s)',
                $table,
                $accountId,
                $key,
                $value,
                $reason,
                $grantedBy,
                $now,
                $now
            );
        } else {
            $this->db->execute(
                'INSERT INTO %i (account_id, entitlement_key, value, reason, granted_by, expires_at, created_at, '
                    . 'updated_at) VALUES (%d, %s, %d, %s, %d, %s, %s, %s)',
                $table,
                $accountId,
                $key,
                $value,
                $reason,
                $grantedBy,
                $expiresAt,
                $now,
                $now
            );
        }
        return (int) $this->db->fetchValue('SELECT LAST_INSERT_ID() FROM DUAL WHERE %d = 1', 1);
    }

    public function revokeOverride(int $accountId, int $overrideId, int $revokedBy, string $now): bool
    {
        return $this->db->execute(
            'UPDATE %i SET revoked_at = %s, revoked_by = %d, updated_at = %s '
                . 'WHERE id = %d AND account_id = %d AND revoked_at IS NULL',
            $this->prefix->table('account_overrides'),
            $now,
            $revokedBy,
            $now,
            $overrideId,
            $accountId
        ) === 1;
    }

    /** @return list<string> */
    private function tables(): array
    {
        return [
            $this->prefix->table('accounts'),
            $this->prefix->table('subscriptions'),
            $this->prefix->table('plan_versions'),
            $this->prefix->table('plans'),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, public_id: string, name: string, admin_status: string, plan_code: ?string,
     *     plan_name: ?string, plan_version: ?int, status: ?string, trial_ends_at: ?string,
     *     current_period_end: ?string, created_at: string}
     */
    private static function row(array $row): array
    {
        $text = static fn (mixed $value): ?string => $value === null ? null : (string) $value;
        return [
            'id' => (int) $row['id'],
            'public_id' => (string) $row['public_id'],
            'name' => (string) $row['name'],
            'admin_status' => (string) $row['admin_status'],
            'plan_code' => $text($row['plan_code']),
            'plan_name' => $text($row['plan_name']),
            'plan_version' => $row['plan_version'] === null ? null : (int) $row['plan_version'],
            'status' => $text($row['status']),
            'trial_ends_at' => $text($row['trial_ends_at']),
            'current_period_end' => $text($row['current_period_end']),
            'created_at' => (string) $row['created_at'],
        ];
    }
}
