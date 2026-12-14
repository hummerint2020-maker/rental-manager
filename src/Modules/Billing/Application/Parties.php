<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use RentalManager\Modules\Billing\Domain\Party;

/** Renters of the current account; another account's renter is never found. */
interface Parties
{
    public function find(string $publicId): ?Party;

    public function byId(int $renterId): ?Party;
}
