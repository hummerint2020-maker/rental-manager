<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Entitlements;

/** Seats taken in the current account: active owners and managers plus usable staff invitations (`users.max`). Read by the System Admin screens. */
interface StaffMeter
{
    public function used(): int;
}
