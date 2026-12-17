<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Errors\StorageException;
use RentalManager\Kernel\Export\AccountExportSource;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;

/**
 * Reads the account's business records for its data export (PLAN T9.5). Every statement is read-only and binds the
 * context's account_id. account_id itself is left out of every file, and so are values that are useless or unsafe
 * outside the plugin: the sealed national id (only its last four digits are exported) and storage keys. Control
 * tables (outbox, audit, idempotency, invitations, notifications) are not account data and are not exported.
 */
final class WpdbAccountExportSource implements AccountExportSource
{
    /** Export file => columns left out besides account_id, in the order the files appear in the ZIP. */
    private const TABLES = [
        'account_settings' => [],
        'memberships' => [],
        'units' => [],
        'renters' => ['id_number_enc'],
        'contracts' => [],
        'contract_openings' => [],
        'contract_amendments' => [],
        'charges' => [],
        'transactions' => [],
        'allocations' => [],
        'receipts' => [],
        'deposit_transfers' => [],
        'deposit_settlements' => [],
        'deposit_settlement_lines' => [],
        'payment_submissions' => [],
        'submission_items' => [],
        'submission_events' => [],
        'expenses' => [],
        'maintenance_requests' => [],
        'maintenance_updates' => [],
        'documents' => ['storage_key'],
        'activity' => [],
    ];

    private const BATCH = 500;

    private const EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly TablePrefix $prefix,
        private readonly StorageInterface $storage
    ) {
    }

    public function tables(): array
    {
        return array_keys(self::TABLES);
    }

    public function rows(string $table): iterable
    {
        if (!array_key_exists($table, self::TABLES)) {
            return;
        }
        $skip = array_merge(['account_id'], self::TABLES[$table]);
        $name = $this->prefix->table($table);
        $columns = [];
        foreach ($this->db->fetchAll('SHOW COLUMNS FROM %i', $name) as $column) {
            $field = (string) $column['Field'];
            if (!in_array($field, $skip, true)) {
                $columns[] = $field;
            }
        }
        yield $columns;
        $last = 0;
        do {
            $rows = $this->db->fetchAll(
                'SELECT * FROM %i WHERE account_id = %d AND id > %d ORDER BY id LIMIT %d',
                $name,
                $this->context->accountId,
                $last,
                self::BATCH
            );
            foreach ($rows as $row) {
                $last = (int) $row['id'];
                yield array_map(static fn (string $field): string => self::text($row[$field] ?? null), $columns);
            }
        } while (count($rows) === self::BATCH);
    }

    public function documents(\Closure $each): int
    {
        $count = 0;
        $last = 0;
        do {
            $rows = $this->db->fetchAll(
                "SELECT id, public_id, name, mime, storage_key FROM %i WHERE account_id = %d AND status = 'attached' "
                    . 'AND id > %d ORDER BY id LIMIT %d',
                $this->prefix->table('documents'),
                $this->context->accountId,
                $last,
                self::BATCH
            );
            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $count += $this->hand($row, $each) ? 1 : 0;
            }
        } while (count($rows) === self::BATCH);
        return $count;
    }

    /**
     * @param array<string, mixed> $row
     * @param \Closure(string, resource): void $each
     */
    private function hand(array $row, \Closure $each): bool
    {
        try {
            $stream = $this->storage->open(self::text($row['storage_key'] ?? null));
        } catch (StorageException) {
            return false;
        }
        try {
            $each(self::path($row), $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        return true;
    }

    /** @param array<string, mixed> $row */
    private static function path(array $row): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', self::text($row['name'] ?? null)) ?? '';
        $name = mb_substr(trim($name, " ._"), 0, 100, 'UTF-8');
        $extension = self::EXTENSIONS[self::text($row['mime'] ?? null)] ?? 'bin';
        return 'documents/' . self::text($row['public_id'] ?? null) . ($name === '' ? '' : '-' . $name)
            . '.' . $extension;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
