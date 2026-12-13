<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Modules\Identity\Domain\Invitation;

final class ListInvitations
{
    public function __construct(private readonly InvitationStore $invitations, private readonly Clock $clock)
    {
    }

    /** @return list<Invitation> */
    public function __invoke(): array
    {
        return $this->invitations->pending($this->clock->now());
    }
}
