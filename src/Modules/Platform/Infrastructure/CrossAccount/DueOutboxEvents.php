<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure\CrossAccount;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Kernel\Tenancy\CrossAccount;
use wpdb;

final class DueOutboxEvents implements DueEvents, CrossAccount
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
        private readonly ?string $table = null
    ) {
    }

    public function nextBatch(): array
    {
        /** @var wpdb $wordpress */
        $wordpress = $GLOBALS['wpdb'];
        $rows = $this->db->fetchAll(
            "SELECT id, account_id FROM %i WHERE status IN ('pending','processing') AND available_at <= %s "
                . 'ORDER BY available_at, id LIMIT 50',
            $this->table ?? $wordpress->prefix . 'rm_outbox',
            $this->clock->now()->format('Y-m-d H:i:s')
        );
        return array_map(static fn (array $row): array => [
            'account_id' => (int) $row['account_id'], 'event_id' => (int) $row['id'],
        ], $rows);
    }
}
