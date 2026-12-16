<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Activity\Application\ActivityStore;
use RentalManager\Modules\Activity\Domain\ActivityEntry;

final class WpdbActivity extends TenantRepository implements ActivityStore
{
    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly Clock $clock,
        private readonly string $table
    ) {
        parent::__construct($db, $context);
    }

    public function add(
        string $eventId,
        string $scope,
        string $scopeId,
        string $type,
        array $data,
        DateTimeImmutable $occurredAt
    ): void {
        // The UNIQUE (account_id, event_id, scope_type, scope_id) key keeps the first row; a repeat changes nothing.
        $this->db->execute(
            'INSERT INTO %i (account_id, event_id, scope_type, scope_id, type, data, occurred_at, created_at) '
                . 'VALUES (%d, %s, %s, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE id = id',
            $this->table,
            $this->context->accountId,
            $eventId,
            $scope,
            $scopeId,
            $type,
            json_encode((object) $data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            self::time($occurredAt),
            self::time($this->clock->now())
        );
    }

    public function page(string $scope, string $scopeId, int $offset, int $limit): array
    {
        $where = ' WHERE account_id = %d AND scope_type = %s AND scope_id = %s';
        $params = [$this->table, $this->context->accountId, $scope, $scopeId];
        $total = (int) ($this->db->fetchRow('SELECT COUNT(*) AS n FROM %i' . $where, ...$params)['n'] ?? 0);
        $rows = $this->db->fetchAll(
            'SELECT event_id, type, data, occurred_at FROM %i' . $where
                . ' ORDER BY occurred_at DESC, id DESC LIMIT %d OFFSET %d',
            ...[...$params, $limit, $offset]
        );
        return [array_map(static function (array $row): ActivityEntry {
            $data = json_decode((string) $row['data'], true, 512, JSON_THROW_ON_ERROR);
            return new ActivityEntry(
                (string) $row['event_id'],
                (string) $row['type'],
                is_array($data) ? array_filter(
                    $data,
                    static fn (mixed $value): bool => is_int($value) || is_string($value) || is_bool($value)
                ) : [],
                new DateTimeImmutable((string) $row['occurred_at'], new DateTimeZone('UTC'))
            );
        }, $rows), $total];
    }

    public function forget(array $eventIds): void
    {
        foreach (array_chunk($eventIds, 200) as $chunk) {
            $this->db->execute(
                'DELETE FROM %i WHERE account_id = %d AND event_id IN ('
                    . implode(', ', array_fill(0, count($chunk), '%s')) . ')',
                $this->table,
                $this->context->accountId,
                ...$chunk
            );
        }
    }

    private static function time(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
