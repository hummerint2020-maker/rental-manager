<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Api\Query;

/** Read-only facts about a renter's contracts, for the Renters module. */
interface RenterContracts
{
    /** Whether the renter has a contract in status `active` (DOMAIN §6), today or starting later. */
    public function renterHasActiveContract(int $renterId): bool;
}
