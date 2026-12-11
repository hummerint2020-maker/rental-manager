<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Tenancy;

interface AccountResolver
{
    /** Resolve an authenticated user and X-RM-Account public id, or throw. */
    public function resolve(int $userId, string $accountPublicId): AccountContext;
}
