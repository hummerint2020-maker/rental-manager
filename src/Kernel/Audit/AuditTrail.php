<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

/** Reads the current account's audit log, newest first, for the System Admin screens (PLAN T9.3). */
interface AuditTrail
{
    /**
     * @return list<array{action: string, entity_type: string, entity_id: int, actor_type: string,
     *     actor_user_id: ?int, reason: ?string, created_at: string}>
     */
    public function recent(int $limit): array;
}
