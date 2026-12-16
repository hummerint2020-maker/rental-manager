<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\AccessMode;

/** Every account in full access mode, for tests and tools that build an Authorizer by hand. */
final class FullAccessModes implements AccessModes
{
    public function current(AccountContext $context): AccessMode
    {
        return AccessMode::Full;
    }

    public function blockedMessage(AccountContext $context): string
    {
        return '';
    }
}
