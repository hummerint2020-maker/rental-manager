<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Application\ExportStore;
use RentalManager\Modules\Platform\Domain\DataExport;
use RuntimeException;

/** Tenant repository for rm_exports: every statement binds the context's account_id. Times are UTC. */
final class WpdbExports implements ExportStore
{
    private const COLUMNS = 'id, public_id, requested_by, include_documents, status, storage_key, size_bytes, '
        . 'completed_at, expires_at, created_at';

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
    }

    public function add(int $requestedBy, bool $includeDocuments, DateTimeImmutable $now): DataExport
    {
        $publicId = $this->ids->generate();
        $time = self::time($now);
        $this->db->execute(
            'INSERT INTO %i (account_id, public_id, requested_by, include_documents, status, created_at, updated_at) '
                . 'VALUES (%d, %s, %d, %d, %s, %s, %s)',
            $this->table,
            $this->context->accountId,
            $publicId,
            $requestedBy,
            $includeDocuments ? 1 : 0,
            'pending',
            $time,
            $time
        );
        return $this->find($publicId) ?? throw new RuntimeException('The new export could not be read back.');
    }

    public function find(string $publicId): ?DataExport
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::export($row);
    }

    public function lock(string $publicId): ?DataExport
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s FOR UPDATE',
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::export($row);
    }

    public function newestPending(): ?DataExport
    {
        $row = $this->db->fetchRow(
            "SELECT " . self::COLUMNS . " FROM %i WHERE account_id = %d AND status = 'pending' "
                . 'ORDER BY id DESC LIMIT 1 FOR UPDATE',
            $this->table,
            $this->context->accountId
        );
        return $row === null ? null : self::export($row);
    }

    public function recent(int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d ORDER BY id DESC LIMIT %d',
            $this->table,
            $this->context->accountId,
            $limit
        );
        return array_map(self::export(...), $rows);
    }

    public function complete(
        int $exportId,
        string $storageKey,
        int $sizeBytes,
        DateTimeImmutable $now,
        DateTimeImmutable $expiresAt
    ): void {
        $this->db->execute(
            'UPDATE %i SET status = %s, storage_key = %s, size_bytes = %d, completed_at = %s, expires_at = %s, '
                . 'updated_at = %s WHERE account_id = %d AND id = %d',
            $this->table,
            'ready',
            $storageKey,
            $sizeBytes,
            self::time($now),
            self::time($expiresAt),
            self::time($now),
            $this->context->accountId,
            $exportId
        );
    }

    public function expiredWithFiles(DateTimeImmutable $now, int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM %i WHERE account_id = %d AND status = 'ready' "
                . 'AND storage_key IS NOT NULL AND expires_at <= %s ORDER BY id LIMIT %d',
            $this->table,
            $this->context->accountId,
            self::time($now),
            $limit
        );
        return array_map(self::export(...), $rows);
    }

    public function forgetFile(int $exportId, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'UPDATE %i SET storage_key = NULL, updated_at = %s WHERE account_id = %d AND id = %d',
            $this->table,
            self::time($now),
            $this->context->accountId,
            $exportId
        );
    }

    /** @param array<string, mixed> $row */
    private static function export(array $row): DataExport
    {
        $utc = new DateTimeZone('UTC');
        $time = static fn (mixed $value): ?DateTimeImmutable => $value === null
            ? null : new DateTimeImmutable((string) $value, $utc);
        return new DataExport(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['requested_by'],
            (int) $row['include_documents'] === 1,
            (string) $row['status'],
            $row['storage_key'] === null ? null : (string) $row['storage_key'],
            $row['size_bytes'] === null ? null : (int) $row['size_bytes'],
            $time($row['completed_at']),
            $time($row['expires_at']),
            new DateTimeImmutable((string) $row['created_at'], $utc)
        );
    }

    private static function time(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
