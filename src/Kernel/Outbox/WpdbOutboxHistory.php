<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\AccountContext;

final class WpdbOutboxHistory implements OutboxHistory
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table
    ) {
    }

    public function after(int $afterId, int $limit, array $names): array
    {
        if ($names === []) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT id, public_id, event_name, payload_json, created_at FROM %i WHERE account_id = %d AND id > %d '
                . 'AND event_name IN (' . implode(', ', array_fill(0, count($names), '%s')) . ') ORDER BY id LIMIT %d',
            $this->table,
            $this->context->accountId,
            $afterId,
            ...[...$names, $limit]
        );
        return array_map(static function (array $row): array {
            $payload = json_decode((string) $row['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            return [
                'id' => (int) $row['id'],
                'event_id' => (string) $row['public_id'],
                'name' => (string) $row['event_name'],
                'payload' => is_array($payload) ? $payload : [],
                'created_at' => self::time((string) $row['created_at']),
            ];
        }, $rows);
    }

    public function recordedAt(string $eventId): ?DateTimeImmutable
    {
        $at = $this->db->fetchValue(
            'SELECT created_at FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table,
            $this->context->accountId,
            $eventId
        );
        return $at === null ? null : self::time($at);
    }

    private static function time(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
