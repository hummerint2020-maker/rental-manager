<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Notifications\Application\NotificationStore;
use RentalManager\Modules\Notifications\Domain\Notification;

final class WpdbNotifications extends TenantRepository implements NotificationStore
{
    private const COLUMNS = 'id, public_id, type, entity_type, entity_id, data, read_at, created_at';

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $notifications,
        private readonly string $preferences,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        int $userId,
        string $type,
        string $entityType,
        string $entityId,
        string $dedupeKey,
        array $data,
        DateTimeImmutable $now
    ): bool {
        $stamp = self::time($now);
        // The UNIQUE (account_id, user_id, dedupe_key) key keeps the first row; a repeat changes nothing.
        return $this->db->execute(
            'INSERT INTO %i (public_id, account_id, user_id, type, entity_type, entity_id, dedupe_key, data, '
                . 'created_at, updated_at) VALUES (%s, %d, %d, %s, %s, %s, %s, %s, %s, %s) '
                . 'ON DUPLICATE KEY UPDATE id = id',
            $this->notifications,
            $this->ids->generate(),
            $this->context->accountId,
            $userId,
            $type,
            $entityType,
            $entityId,
            $dedupeKey,
            json_encode((object) $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $stamp,
            $stamp
        ) === 1;
    }

    public function page(int $userId, bool $unreadOnly, int $offset, int $limit): array
    {
        $where = ' WHERE user_id = %d AND account_id = %d' . ($unreadOnly ? ' AND read_at IS NULL' : '');
        $params = [$this->notifications, $userId, $this->context->accountId];
        $total = (int) ($this->db->fetchRow('SELECT COUNT(*) AS n FROM %i' . $where, ...$params)['n'] ?? 0);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM %i' . $where . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d',
            ...[...$params, $limit, $offset]
        );
        return [array_map(self::notification(...), $rows), $total];
    }

    public function unread(int $userId): int
    {
        return (int) ($this->db->fetchRow(
            'SELECT COUNT(*) AS n FROM %i WHERE user_id = %d AND account_id = %d AND read_at IS NULL',
            $this->notifications,
            $userId,
            $this->context->accountId
        )['n'] ?? 0);
    }

    public function find(int $userId, string $publicId): ?Notification
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND user_id = %d AND public_id = %s',
            $this->notifications,
            $this->context->accountId,
            $userId,
            $publicId
        );
        return $row === null ? null : self::notification($row);
    }

    public function unsent(int $userId, string $dedupeKey): ?Notification
    {
        $row = $this->db->fetchRow(
            'SELECT ' . self::COLUMNS . ' FROM %i WHERE account_id = %d AND user_id = %d AND dedupe_key = %s '
                . 'AND emailed_at IS NULL',
            $this->notifications,
            $this->context->accountId,
            $userId,
            $dedupeKey
        );
        return $row === null ? null : self::notification($row);
    }

    public function markEmailed(int $id, DateTimeImmutable $now): void
    {
        $stamp = self::time($now);
        $this->db->execute(
            'UPDATE %i SET emailed_at = %s, updated_at = %s WHERE account_id = %d AND id = %d',
            $this->notifications,
            $stamp,
            $stamp,
            $this->context->accountId,
            $id
        );
    }

    public function markRead(int $userId, int $id, DateTimeImmutable $now): void
    {
        $stamp = self::time($now);
        $this->db->execute(
            'UPDATE %i SET read_at = %s, updated_at = %s WHERE account_id = %d AND user_id = %d AND id = %d '
                . 'AND read_at IS NULL',
            $this->notifications,
            $stamp,
            $stamp,
            $this->context->accountId,
            $userId,
            $id
        );
    }

    public function markAllRead(int $userId, DateTimeImmutable $now): int
    {
        $stamp = self::time($now);
        return $this->db->execute(
            'UPDATE %i SET read_at = %s, updated_at = %s WHERE user_id = %d AND account_id = %d AND read_at IS NULL',
            $this->notifications,
            $stamp,
            $stamp,
            $userId,
            $this->context->accountId
        );
    }

    public function emailChoices(int $userId): array
    {
        $row = $this->select($this->preferences, ['user_id' => $userId])[0] ?? null;
        $saved = $row === null ? [] : json_decode((string) $row['email'], true);
        $choices = [];
        foreach (is_array($saved) ? $saved : [] as $kind => $on) {
            if (is_string($kind) && is_bool($on)) {
                $choices[$kind] = $on;
            }
        }
        return $choices;
    }

    public function saveEmailChoices(int $userId, array $choices, DateTimeImmutable $now): void
    {
        $stamp = self::time($now);
        $this->db->execute(
            'INSERT INTO %i (account_id, user_id, email, created_at, updated_at) VALUES (%d, %d, %s, %s, %s) '
                . 'ON DUPLICATE KEY UPDATE email = VALUES(email), updated_at = VALUES(updated_at)',
            $this->preferences,
            $this->context->accountId,
            $userId,
            json_encode((object) $choices, JSON_THROW_ON_ERROR),
            $stamp,
            $stamp
        );
    }

    /** @param array<string, mixed> $row */
    private static function notification(array $row): Notification
    {
        $data = json_decode((string) $row['data'], true);
        $clean = [];
        foreach (is_array($data) ? $data : [] as $key => $value) {
            if (is_string($key) && (is_scalar($value) || $value === null) && !is_float($value)) {
                $clean[$key] = $value;
            }
        }
        $utc = new DateTimeZone('UTC');
        return new Notification(
            (int) $row['id'],
            (string) $row['public_id'],
            (string) $row['type'],
            (string) $row['entity_type'],
            (string) $row['entity_id'],
            $clean,
            $row['read_at'] === null ? null : new DateTimeImmutable((string) $row['read_at'], $utc),
            new DateTimeImmutable((string) $row['created_at'], $utc)
        );
    }

    private static function time(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
