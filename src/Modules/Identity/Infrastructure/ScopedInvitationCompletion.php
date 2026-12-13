<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Application\CompleteInvitation;
use RentalManager\Modules\Identity\Application\InvitationCompletion;
use RentalManager\Modules\Identity\Domain\MembershipKey;

/** Runs CompleteInvitation in the invitation's account, acting as the accepting user. */
final class ScopedInvitationCompletion implements InvitationCompletion
{
    public function __construct(private readonly Container $root)
    {
    }

    public function complete(int $accountId, string $tokenHash, int $userId): MembershipKey
    {
        $scope = $this->root->scope(new AccountContext($accountId, $userId, null, 'invitee', 'user'));
        /** @var CompleteInvitation $complete */
        $complete = $scope->get(CompleteInvitation::class);
        return $complete($tokenHash, $userId);
    }
}
