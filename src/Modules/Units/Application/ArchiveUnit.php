<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;

/**
 * POST /units/{id}/archive and /restore. A unit with an active contract cannot be archived (DOMAIN §5);
 * restoring counts against `units.max` again.
 */
final class ArchiveUnit
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly UnitStore $units,
        private readonly UnitAccess $access,
        private readonly UnitOccupancy $occupancy,
        private readonly UnitQuota $quota,
        private readonly Clock $clock
    ) {
    }

    /** @return array<string, mixed> */
    public function archive(string $publicId): array
    {
        return $this->work->run(function () use ($publicId): array {
            $unit = $this->access->load($publicId, true);
            if (!$unit->archived()) {
                if ($this->occupancy->hasActiveContract($unit->id)) {
                    throw new DomainRuleException('unit_has_active_contract', 'A unit with an active contract stays.');
                }
                $now = $this->clock->now();
                $this->units->setArchivedAt($unit, $now, $now);
                $this->audit->record('unit.archived', 'unit', $unit->id, ['archived' => false], ['archived' => true]);
            }
            return $this->access->view($this->access->load($publicId));
        });
    }

    /** @return array<string, mixed> */
    public function restore(string $publicId): array
    {
        return $this->work->run(function () use ($publicId): array {
            $this->quota->lock();
            $unit = $this->access->load($publicId, true);
            if ($unit->archived()) {
                $this->quota->check();
                $this->units->setArchivedAt($unit, null, $this->clock->now());
                $this->audit->record('unit.restored', 'unit', $unit->id, ['archived' => true], ['archived' => false]);
            }
            return $this->access->view($this->access->load($publicId));
        });
    }
}
