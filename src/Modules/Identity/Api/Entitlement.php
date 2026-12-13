<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

use RentalManager\Kernel\Tenancy\AccountContext;

/** Gate 4: a plan limit or feature the action consumes. Implementations throw an ApplicationError when exceeded. */
interface Entitlement
{
    public function assert(AccountContext $context): void;
}
