<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Tenancy;

/** Looks up an account's public id, which names its folder in private storage (AGENTS.md: file paths). */
interface AccountPublicIds
{
    public function publicId(int $accountId): string;
}
