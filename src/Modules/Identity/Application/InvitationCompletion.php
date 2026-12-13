<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Modules\Identity\Domain\MembershipKey;

/** Port: runs CompleteInvitation in the invitation's account scope. */
interface InvitationCompletion
{
    public function complete(int $accountId, string $tokenHash, int $userId): MembershipKey;
}
