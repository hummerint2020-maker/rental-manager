<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;

/** Port: rm_login_identifiers, the mobile and email values users sign in with. */
interface LoginIdentifiers
{
    public function userFor(string $value): ?int;

    public function add(int $userId, string $type, string $value, DateTimeImmutable $now): void;
}
