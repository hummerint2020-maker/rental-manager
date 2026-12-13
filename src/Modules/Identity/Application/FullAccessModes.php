<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\AccessMode;

/** Stub until Phase 9: every account is in full access mode. */
final class FullAccessModes implements AccessModes
{
    public function current(AccountContext $context): AccessMode
    {
        return AccessMode::Full;
    }
}
