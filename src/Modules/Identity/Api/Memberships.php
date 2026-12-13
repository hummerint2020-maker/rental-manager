<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/** Membership writes for the current account, inside the caller's unit of work. */
interface Memberships
{
    /** Adds an active owner membership and returns its id and public id. */
    public function addOwner(int $userId): MembershipRef;
}
