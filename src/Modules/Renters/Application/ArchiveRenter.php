<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Modules\Leasing\Api\Query\RenterContracts;

/** POST /renters/{id}/archive and /restore. A renter with an active contract stays, as units do (DOMAIN §5). */
final class ArchiveRenter
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly RenterStore $renters,
        private readonly RenterAccess $access,
        private readonly RenterContracts $contracts,
        private readonly Clock $clock
    ) {
    }

    /** @return array<string, mixed> */
    public function archive(string $publicId): array
    {
        return $this->work->run(function () use ($publicId): array {
            $renter = $this->access->load($publicId, true);
            if (!$renter->archived()) {
                if ($this->contracts->renterHasActiveContract($renter->id)) {
                    throw new DomainRuleException(
                        'renter_has_active_contract',
                        'A renter with an active contract cannot be archived.'
                    );
                }
                $now = $this->clock->now();
                $this->renters->setArchivedAt($renter, $now, $now);
                $this->audit->record(
                    'renter.archived',
                    'renter',
                    $renter->id,
                    ['archived' => false],
                    ['archived' => true]
                );
            }
            return $this->access->view($this->access->load($publicId));
        });
    }

    /** @return array<string, mixed> */
    public function restore(string $publicId): array
    {
        return $this->work->run(function () use ($publicId): array {
            $renter = $this->access->load($publicId, true);
            if ($renter->archived()) {
                $this->renters->setArchivedAt($renter, null, $this->clock->now());
                $this->audit->record(
                    'renter.restored',
                    'renter',
                    $renter->id,
                    ['archived' => true],
                    ['archived' => false]
                );
            }
            return $this->access->view($this->access->load($publicId));
        });
    }
}
