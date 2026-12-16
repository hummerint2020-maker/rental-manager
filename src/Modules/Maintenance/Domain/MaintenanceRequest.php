<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Domain;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\DomainRuleException;

/** A repair request on a unit (DOMAIN §14) and the status machine it follows. */
final class MaintenanceRequest
{
    public const TITLE_MAX = 190;
    public const DESCRIPTION_MAX = 4000;
    public const ASSIGNEE_MAX = 190;

    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly int $unitId,
        public readonly ?int $renterId,
        public readonly string $title,
        public readonly ?string $description,
        private MaintenanceStatus $status,
        private ?string $assignee,
        private ?int $expenseId,
        public readonly ?int $reportedBy,
        public readonly string $reporterType,
        public readonly DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
        private ?DateTimeImmutable $resolvedAt = null,
        private ?DateTimeImmutable $closedAt = null,
        private ?DateTimeImmutable $cancelledAt = null
    ) {
    }

    public function status(): MaintenanceStatus
    {
        return $this->status;
    }

    public function assignee(): ?string
    {
        return $this->assignee;
    }

    public function expenseId(): ?int
    {
        return $this->expenseId;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function resolvedAt(): ?DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function cancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function assign(string $assignee, DateTimeImmutable $now): void
    {
        $this->move(MaintenanceStatus::Assigned, $now);
        $this->assignee = $assignee;
    }

    public function start(DateTimeImmutable $now): void
    {
        $this->move(MaintenanceStatus::InProgress, $now);
    }

    public function resolve(?int $expenseId, DateTimeImmutable $now): void
    {
        $this->move(MaintenanceStatus::Resolved, $now);
        $this->expenseId = $expenseId;
        $this->resolvedAt = $now;
    }

    public function close(DateTimeImmutable $now): void
    {
        $this->move(MaintenanceStatus::Closed, $now);
        $this->closedAt = $now;
    }

    public function cancel(DateTimeImmutable $now): void
    {
        $this->move(MaintenanceStatus::Cancelled, $now);
        $this->cancelledAt = $now;
    }

    /** A note or photos change nothing but the time it was last touched. */
    public function touch(DateTimeImmutable $now): void
    {
        if ($this->status->finished()) {
            throw self::wrongStatus();
        }
        $this->updatedAt = $now;
    }

    /** Throws maintenance_wrong_status unless the request can move to $next now. */
    public function ensureCanMoveTo(MaintenanceStatus $next): void
    {
        if (!$this->status->canMoveTo($next)) {
            throw self::wrongStatus();
        }
    }

    private function move(MaintenanceStatus $next, DateTimeImmutable $now): void
    {
        if (!$this->status->canMoveTo($next)) {
            throw self::wrongStatus();
        }
        $this->status = $next;
        $this->updatedAt = $now;
    }

    private static function wrongStatus(): DomainRuleException
    {
        return new DomainRuleException(
            'maintenance_wrong_status',
            'This maintenance request is not in a state that allows this step.'
        );
    }
}
