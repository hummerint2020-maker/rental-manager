<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: WordPress sign-in sessions. */
interface Sessions
{
    /** Signs the user out everywhere when no active membership is left in any account (DOMAIN §4). */
    public function endIfNoMemberships(int $userId): void;
}
