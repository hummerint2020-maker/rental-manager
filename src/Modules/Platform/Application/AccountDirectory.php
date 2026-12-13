<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Modules\Platform\Domain\AccountSummary;

/** Port: account lookups by id or public id, before any account context exists. */
interface AccountDirectory
{
    public function find(int $id): ?AccountSummary;

    public function findByPublicId(string $publicId): ?AccountSummary;
}
