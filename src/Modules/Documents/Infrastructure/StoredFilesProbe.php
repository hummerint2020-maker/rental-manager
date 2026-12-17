<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

use RentalManager\Kernel\Backup\RestoreFinding;
use RentalManager\Kernel\Backup\RestoreProbe;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use Throwable;

/**
 * Restore check (PLAN T11.3): every document row of the account has its file in private storage, with the size
 * and SHA-256 checksum recorded at upload. A miss means the storage folder and the database were not backed up
 * at the same time, or the storage folder did not come back.
 */
final class StoredFilesProbe implements RestoreProbe
{
    private const PAGE = 200;

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly StorageInterface $storage,
        private readonly string $table
    ) {
    }

    public function check(): RestoreFinding
    {
        $checked = 0;
        $problems = [];
        $after = 0;
        do {
            $rows = $this->db->fetchAll(
                'SELECT id, public_id, storage_key, size_bytes, checksum FROM %i'
                    . ' WHERE account_id = %d AND id > %d ORDER BY id LIMIT %d',
                $this->table,
                $this->context->accountId,
                $after,
                self::PAGE
            );
            foreach ($rows as $row) {
                $after = (int) $row['id'];
                $checked++;
                $key = (string) $row['storage_key'];
                $problem = $this->problem($key, (int) $row['size_bytes'], (string) $row['checksum']);
                if ($problem !== null) {
                    $problems[] = sprintf('Document %s: %s', (string) $row['public_id'], $problem);
                }
            }
        } while (count($rows) === self::PAGE);
        $label = 'Document files are in storage and unchanged';
        return RestoreFinding::of('documents.files', $label, $checked, $problems);
    }

    private function problem(string $key, int $size, string $checksum): ?string
    {
        try {
            if (!$this->storage->exists($key)) {
                return 'the file is missing.';
            }
            if ($this->storage->size($key) !== $size) {
                return 'the file size differs from the record.';
            }
            $stream = $this->storage->open($key);
            try {
                $hash = hash_init('sha256');
                hash_update_stream($hash, $stream);
                $actual = hash_final($hash);
            } finally {
                fclose($stream);
            }
        } catch (Throwable) {
            return 'the file cannot be read.';
        }
        return hash_equals($checksum, $actual) ? null : 'the file contents differ from the record.';
    }
}
