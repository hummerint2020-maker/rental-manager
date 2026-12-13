<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

use RentalManager\Kernel\Tenancy\AccountContext;

/**
 * Gate 3: whether the caller may touch one loaded resource. Renters must be limited to rows tied to
 * $context->renterId. Returning false yields 404, never 403.
 */
interface ResourcePolicy
{
    public function permits(AccountContext $context): bool;
}
