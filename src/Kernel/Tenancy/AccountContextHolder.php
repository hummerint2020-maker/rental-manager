<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Tenancy;

use LogicException;

final class AccountContextHolder
{
    public function __construct(private readonly ?AccountContext $context = null)
    {
    }

    public function current(): AccountContext
    {
        return $this->context ?? throw new LogicException('No account context is active.');
    }
}
