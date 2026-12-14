<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\Membership;

/**
 * Removes a member from the context's account. Access ends on the next request because every
 * request re-reads memberships; sessions end too when the user has no other account (DOMAIN §4).
 */
final class RemoveMembership
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly MembershipStore $memberships,
        private readonly Sessions $sessions,
        private readonly Clock $clock,
        private readonly AccountContext $context
    ) {
    }

    public function __invoke(string $publicId): void
    {
        /** @var Membership $removed */
        $removed = $this->work->run(function () use ($publicId): Membership {
            $membership = $this->memberships->lockActive($publicId);
            if ($membership === null) {
                throw new NotFound('not_found', 'Unknown membership.');
            }
            if ($membership->role === 'owner' && $this->memberships->lockActiveOwners() <= 1) {
                throw new DomainRuleException('last_owner', 'The last active owner cannot be removed.');
            }
            if ($membership->userId === $this->context->userId) {
                throw new DomainRuleException('own_membership', 'You cannot remove yourself from the account.');
            }
            $this->memberships->markRemoved($membership, $this->clock->now());
            $this->audit->record(
                'membership.removed',
                'membership',
                $membership->id,
                ['status' => 'active', 'role' => $membership->role],
                ['status' => 'removed']
            );
            return $membership;
        });
        $this->sessions->endIfNoMemberships($removed->userId);
    }
}
