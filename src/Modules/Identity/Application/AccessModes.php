<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\AccessMode;

/** Port: the current access mode of the context's account. Subscriptions bind the real source in Phase 9. */
interface AccessModes
{
    public function current(AccountContext $context): AccessMode;
}
