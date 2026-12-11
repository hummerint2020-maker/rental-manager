<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;

final class AuditBatch extends TenantRepository
{
    public function __construct(
        Connection $connection,
        AccountContext $context,
        private readonly string $table,
        private readonly AuditRequest $request,
        private readonly Clock $clock
    ) {
        parent::__construct($connection, $context);
    }

    /**
     * @param list<object> $events
     * @param list<array<string, mixed>> $entries
     */
    public function flush(array $events, array $entries): void
    {
        if ($events !== []) {
            throw new LogicException('An outbox writer is required to commit recorded events.');
        }
        foreach ($entries as $data) {
            $entry = $data['entry'] ?? null;
            if (!$entry instanceof AuditEntry) {
                throw new LogicException('Invalid buffered audit entry.');
            }
            $time = $this->clock->now()->format('Y-m-d H:i:s');
            $this->insert($this->table, [
                'actor_type' => $this->context->actorType,
                'actor_user_id' => $this->context->userId,
                'membership_id' => $this->context->membershipId,
                'actor_role' => $this->context->role,
                'on_behalf_of_account' => $this->context->actorType === 'support' ? $this->context->accountId : null,
                'action' => $entry->action,
                'entity_type' => $entry->entityType,
                'entity_id' => $entry->entityId,
                'diff_json' => $entry->diffJson,
                'meta_json' => $entry->metaJson,
                'request_id' => $this->request->id,
                'ip_address' => $this->request->ip,
                'created_at' => $time,
                'updated_at' => $time,
            ]);
        }
    }
}
