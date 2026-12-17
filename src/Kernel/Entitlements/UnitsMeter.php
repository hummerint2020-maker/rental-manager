<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Entitlements;

/** Active units in the current account (`units.max`). Read by the System Admin screens. */
interface UnitsMeter
{
    public function used(): int;
}
