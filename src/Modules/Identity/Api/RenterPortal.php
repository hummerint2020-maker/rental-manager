<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/** Portal access for renter records of the current account (DOMAIN §4). */
interface RenterPortal
{
    public const ACTIVE = 'active';
    public const INVITED = 'invited';

    /**
     * Issues a renter invitation tied to the renter record and revokes the renter's earlier pending ones,
     * so only the newest link works. Fails with 409 renter_already_linked when a member already holds the renter.
     * Contacts must already be in ContactFormat form; at least one is required.
     */
    public function invite(int $renterId, ?string $email, ?string $mobile): RenterInvite;

    /**
     * @param list<int> $renterIds
     * @return array<int, string> renter id => ACTIVE (a member holds it) or INVITED (a usable invitation waits);
     *         renters with neither are left out
     */
    public function statuses(array $renterIds): array;
}
