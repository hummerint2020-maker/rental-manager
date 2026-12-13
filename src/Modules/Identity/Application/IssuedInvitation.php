<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Modules\Identity\Domain\Invitation;

/** A new invitation and its plain token, which is returned once and never stored. */
final class IssuedInvitation
{
    public function __construct(public readonly Invitation $invitation, public readonly string $token)
    {
    }
}
