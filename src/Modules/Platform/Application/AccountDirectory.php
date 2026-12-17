<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Modules\Platform\Domain\AccountSummary;

/** Port: account lookups by id or public id, before any account context exists. */
interface AccountDirectory
{
    public function find(int $id): ?AccountSummary;

    public function findByPublicId(string $publicId): ?AccountSummary;

    /**
     * Several accounts in one read (T11.2: GET /me must not read one account per membership).
     *
     * @param list<int> $ids
     * @return array<int, AccountSummary> by account id; unknown ids are left out
     */
    public function findMany(array $ids): array;
}
