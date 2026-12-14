<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Tenancy\AccountContext;

/** The account's active members for the users card (owners only, account.users.manage). */
final class ListMembers
{
    public function __construct(
        private readonly MembershipStore $memberships,
        private readonly MemberProfiles $profiles,
        private readonly AccountContext $context
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function __invoke(): array
    {
        $members = [];
        foreach ($this->memberships->active() as $membership) {
            $members[] = ['id' => $membership->publicId, 'role' => $membership->role]
                + $this->profiles->profile($membership->userId)
                + ['is_me' => $membership->userId === $this->context->userId];
        }
        return $members;
    }
}
