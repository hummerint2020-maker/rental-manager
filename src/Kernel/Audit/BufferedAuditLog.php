<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

use RentalManager\Kernel\Db\UnitOfWork;

final class BufferedAuditLog implements AuditLog
{
    public function __construct(private readonly UnitOfWork $work)
    {
    }

    public function record(
        string $action,
        string $entityType,
        int $entityId,
        array $before,
        array $after,
        array $meta = []
    ): void {
        $this->work->recordAudit(['entry' => new AuditEntry($action, $entityType, $entityId, $before, $after, $meta)]);
    }
}
