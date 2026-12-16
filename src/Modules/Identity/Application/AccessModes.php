<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\AccessMode;

/** Port: the current access mode of the context's account (DOMAIN §3). */
interface AccessModes
{
    public function current(AccountContext $context): AccessMode;

    /** The platform admin's support message for a blocked account; '' when unset. */
    public function blockedMessage(AccountContext $context): string;
}
