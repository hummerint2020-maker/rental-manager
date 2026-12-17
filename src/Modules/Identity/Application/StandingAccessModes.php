<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\AccessMode;

/** The access mode from the account's admin status and subscription (DOMAIN §3), read on every request. */
final class StandingAccessModes implements AccessModes
{
    public function __construct(private readonly AccountStanding $standing)
    {
    }

    public function current(AccountContext $context): AccessMode
    {
        return AccessMode::from($this->standing->of($context->accountId)['mode']);
    }

    public function blockedMessage(AccountContext $context): string
    {
        return $this->standing->of($context->accountId)['message'];
    }
}
