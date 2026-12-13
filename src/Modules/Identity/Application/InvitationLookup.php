<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Modules\Identity\Domain\Invitation;

/** Port: cross-account lookup of an invitation by token hash, before any account context exists. */
interface InvitationLookup
{
    public function byTokenHash(string $tokenHash): ?Invitation;
}
