<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\AccountContext;

final class WpdbAuditTrail implements AuditTrail
{
    public const MAX = 200;

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table
    ) {
    }

    public function recent(int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT action, entity_type, entity_id, actor_type, actor_user_id, meta_json, created_at FROM %i '
                . 'WHERE account_id = %d ORDER BY id DESC LIMIT %d',
            $this->table,
            $this->context->accountId,
            max(1, min(self::MAX, $limit))
        );
        return array_map(static function (array $row): array {
            $meta = json_decode((string) $row['meta_json'], true);
            $reason = is_array($meta) && is_string($meta['reason'] ?? null) ? $meta['reason'] : null;
            return [
                'action' => (string) $row['action'],
                'entity_type' => (string) $row['entity_type'],
                'entity_id' => (int) $row['entity_id'],
                'actor_type' => (string) $row['actor_type'],
                'actor_user_id' => $row['actor_user_id'] === null ? null : (int) $row['actor_user_id'],
                'reason' => $reason,
                'created_at' => (string) $row['created_at'],
            ];
        }, $rows);
    }
}
