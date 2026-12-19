<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Application\DocumentStore;
use RentalManager\Modules\Documents\Domain\Document;
use RentalManager\Modules\Documents\Domain\DocumentStatus;
use RentalManager\Modules\Documents\Domain\DocumentType;
use RentalManager\Modules\Documents\Domain\FileFormat;
use RentalManager\Modules\Documents\Domain\PreparedFile;
use RuntimeException;

final class WpdbDocuments extends TenantRepository implements DocumentStore
{
    private const COLUMNS = 'id, public_id, type, status, storage_key, mime, size_bytes, name, checksum, owner_type, '
        . 'owner_id, renter_id, internal, uploaded_by, created_at, attached_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        DocumentType $type,
        PreparedFile $file,
        string $storageKey,
        string $name,
        ?int $uploadedBy,
        DateTimeImmutable $now
    ): Document {
        $publicId = $this->ids->generate();
        $stamp = self::time($now);
        $this->insert($this->table, [
            'public_id' => $publicId,
            'type' => $type->value,
            'sensitivity' => $type->sensitive() ? 'sensitive' : 'normal',
            'status' => DocumentStatus::Pending->value,
            'storage_key' => $storageKey,
            'mime' => $file->format->value,
            'size_bytes' => $file->sizeBytes,
            'name' => $name,
            'checksum' => $file->checksum,
            'internal' => 0,
            'uploaded_by' => $uploadedBy,
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ]);
        return $this->find($publicId) ?? throw new RuntimeException('The new document could not be read back.');
    }

    public function find(string $publicId, bool $forUpdate = false): ?Document
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s'
                . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : self::document($row);
    }

    public function attach(
        Document $document,
        string $ownerType,
        int $ownerId,
        ?int $renterId,
        bool $internal,
        DateTimeImmutable $now
    ): bool {
        $stamp = self::time($now);
        $renter = $renterId === null ? 'NULL' : (string) $renterId;
        return $this->db->execute(
            'UPDATE %i SET status = %s, owner_type = %s, owner_id = %d, renter_id = ' . $renter
                . ', internal = %d, attached_at = %s, updated_at = %s'
                . ' WHERE account_id = %d AND id = %d AND status = %s',
            $this->table,
            DocumentStatus::Attached->value,
            $ownerType,
            $ownerId,
            $internal ? 1 : 0,
            $stamp,
            $stamp,
            $this->context->accountId,
            $document->id,
            DocumentStatus::Pending->value
        ) === 1;
    }

    public function attachedTo(string $ownerType, int $ownerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND owner_type = %s AND owner_id = %d '
                . 'AND status = %s ORDER BY id',
            $this->table,
            $this->context->accountId,
            $ownerType,
            $ownerId,
            DocumentStatus::Attached->value
        );
        return array_map(self::document(...), $rows);
    }

    public function visible(?int $renterId, int $offset, int $limit, ?array $types = null): array
    {
        $where = 'account_id = %d AND status = %s' . ($renterId === null ? '' : ' AND renter_id = %d AND internal = 0');
        $params = [$this->table, $this->context->accountId, DocumentStatus::Attached->value];
        if ($renterId !== null) {
            $params[] = $renterId;
        }
        if ($types !== null) {
            if ($types === []) {
                return [[], 0];
            }
            $where .= ' AND type IN (' . implode(', ', array_fill(0, count($types), '%s')) . ')';
            array_push($params, ...$types);
        }
        $total = (int) $this->db->fetchValue('SELECT COUNT(*) FROM %i WHERE ' . $where, ...$params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE ' . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d',
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::document(...), $rows), $total];
    }

    public function stalePending(DateTimeImmutable $before, int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND status = %s AND created_at < %s '
                . 'ORDER BY created_at, id LIMIT %d',
            $this->table,
            $this->context->accountId,
            DocumentStatus::Pending->value,
            self::time($before),
            $limit
        );
        return array_map(self::document(...), $rows);
    }

    public function remove(Document $document): void
    {
        $this->db->execute(
            'DELETE FROM %i WHERE account_id = %d AND id = %d',
            $this->table,
            $this->context->accountId,
            $document->id
        );
    }

    public function bytesUsed(): int
    {
        return (int) $this->db->fetchValue(
            'SELECT COALESCE(SUM(size_bytes), 0) FROM %i WHERE account_id = %d',
            $this->table,
            $this->context->accountId
        );
    }

    /** @param array<string, mixed> $row */
    private static function document(array $row): Document
    {
        $utc = new DateTimeZone('UTC');
        return new Document(
            (int) $row['id'],
            (string) $row['public_id'],
            DocumentType::from((string) $row['type']),
            DocumentStatus::from((string) $row['status']),
            (string) $row['storage_key'],
            FileFormat::from((string) $row['mime']),
            (int) $row['size_bytes'],
            (string) $row['name'],
            (string) $row['checksum'],
            $row['owner_type'] === null ? null : (string) $row['owner_type'],
            $row['owner_id'] === null ? null : (int) $row['owner_id'],
            $row['renter_id'] === null ? null : (int) $row['renter_id'],
            (int) $row['internal'] === 1,
            $row['uploaded_by'] === null ? null : (int) $row['uploaded_by'],
            new DateTimeImmutable((string) $row['created_at'], $utc),
            $row['attached_at'] === null ? null : new DateTimeImmutable((string) $row['attached_at'], $utc)
        );
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
