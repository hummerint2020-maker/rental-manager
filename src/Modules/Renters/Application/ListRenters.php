<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Modules\Renters\Domain\RenterFilter;

/** GET /renters: filters by party type, archive state and a name/mobile/email search; a renter lists only themself. */
final class ListRenters
{
    public function __construct(private readonly RenterStore $renters, private readonly RenterAccess $access)
    {
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    public function __invoke(?string $partyType, bool $archived, ?string $search, int $offset, int $limit): array
    {
        $filter = new RenterFilter($partyType, $archived, $search);
        [$page, $total] = $this->renters->search($filter, $this->access->onlyId(), $offset, $limit);
        return [$this->access->views($page), $total];
    }
}
