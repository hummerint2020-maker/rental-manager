<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use DateTimeImmutable;
use RentalManager\Modules\Renters\Domain\Renter;
use RentalManager\Modules\Renters\Domain\RenterDetails;
use RentalManager\Modules\Renters\Domain\RenterFilter;

/** Port: renters of the context's account. */
interface RenterStore
{
    public function add(RenterDetails $details, ?string $idSealed, ?string $idLast4, DateTimeImmutable $now): Renter;

    public function find(string $publicId, bool $forUpdate = false): ?Renter;

    public function findById(int $id): ?Renter;

    public function change(Renter $renter, RenterDetails $details, DateTimeImmutable $now): void;

    public function setIdNumber(Renter $renter, ?string $sealed, ?string $last4, DateTimeImmutable $now): void;

    public function setArchivedAt(Renter $renter, ?DateTimeImmutable $archivedAt, DateTimeImmutable $now): void;

    /** @return array{0: list<Renter>, 1: int} one page ordered by name, and the total; $onlyId limits to one renter */
    public function search(RenterFilter $filter, ?int $onlyId, int $offset, int $limit): array;
}
