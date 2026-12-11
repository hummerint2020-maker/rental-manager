<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

interface AuditLog
{
    /**
     * Record audit-safe fields inside the current UnitOfWork callback.
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $meta
     */
    public function record(
        string $action,
        string $entityType,
        int $entityId,
        array $before,
        array $after,
        array $meta = []
    ): void;
}
