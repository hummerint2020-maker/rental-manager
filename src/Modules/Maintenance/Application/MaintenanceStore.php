<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Application;

use DateTimeImmutable;
use RentalManager\Modules\Maintenance\Domain\MaintenanceFilter;
use RentalManager\Modules\Maintenance\Domain\MaintenanceRequest;
use RentalManager\Modules\Maintenance\Domain\MaintenanceStatus;
use RentalManager\Modules\Maintenance\Domain\MaintenanceUpdate;

/** Maintenance requests and their history, always inside the current account. */
interface MaintenanceStore
{
    public function add(
        int $unitId,
        ?int $renterId,
        string $title,
        ?string $description,
        ?int $reportedBy,
        string $reporterType,
        DateTimeImmutable $now
    ): MaintenanceRequest;

    public function find(string $publicId, bool $forUpdate = false): ?MaintenanceRequest;

    public function save(MaintenanceRequest $request): void;

    /**
     * A page of requests, newest first, and the total count.
     *
     * @return array{0: list<MaintenanceRequest>, 1: int}
     */
    public function search(MaintenanceFilter $filter, int $offset, int $limit): array;

    public function addUpdate(
        int $requestId,
        ?int $authorId,
        string $authorType,
        ?MaintenanceStatus $from,
        ?MaintenanceStatus $to,
        ?string $note,
        DateTimeImmutable $now
    ): MaintenanceUpdate;

    /** @return list<MaintenanceUpdate> oldest first */
    public function updates(int $requestId): array;
}
