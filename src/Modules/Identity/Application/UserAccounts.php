<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: WordPress users. */
interface UserAccounts
{
    public function idByEmail(string $email): ?int;

    /** Creates an rm_client user. A null email gets a non-routable placeholder (DOMAIN §4). */
    public function create(?string $email, string $displayName, string $password): int;
}
