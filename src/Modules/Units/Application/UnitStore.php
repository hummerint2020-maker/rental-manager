<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use DateTimeImmutable;
use RentalManager\Modules\Units\Domain\Unit;
use RentalManager\Modules\Units\Domain\UnitFilter;
use RentalManager\Modules\Units\Domain\UnitDetails;

/** Port: the current account's rm_units rows. */
interface UnitStore
{
    public function add(UnitDetails $details, DateTimeImmutable $now): Unit;

    public function find(string $publicId, bool $forUpdate = false): ?Unit;

    public function change(Unit $unit, UnitDetails $details, DateTimeImmutable $now): void;

    public function setArchivedAt(Unit $unit, ?DateTimeImmutable $archivedAt, DateTimeImmutable $now): void;

    public function countActive(): int;

    /**
     * @param list<int>|null $onlyIds restrict to these ids (null: no restriction)
     * @param list<int> $excludeIds
     * @return array{0: list<Unit>, 1: int} the page and the total
     */
    public function search(
        UnitFilter $filter,
        ?array $onlyIds,
        array $excludeIds,
        int $offset,
        int $limit
    ): array;
}
