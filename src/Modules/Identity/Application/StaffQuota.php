<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Sequences\Sequences;
use RentalManager\Modules\Identity\Domain\Role;

/**
 * `users.max` (DOMAIN §16) counts owners and managers. A staff invitation that is still usable holds a seat, so an
 * owner cannot send more invitations than the plan allows. Checked inside the caller's unit of work, under the
 * account's `users.quota` sequence row, so two invitations at once run one after the other.
 */
final class StaffQuota
{
    public function __construct(
        private readonly Sequences $locks,
        private readonly MembershipStore $memberships,
        private readonly InvitationStore $invitations,
        private readonly Entitlements $entitlements
    ) {
    }

    public function reserve(DateTimeImmutable $now): void
    {
        $this->locks->next('users.quota', 'lock');
        $staff = [Role::Owner->value, Role::Manager->value];
        $used = 0;
        foreach ($this->memberships->active() as $membership) {
            $used += in_array($membership->role, $staff, true) ? 1 : 0;
        }
        foreach ($this->invitations->pending($now) as $invitation) {
            $used += in_array($invitation->role, $staff, true) ? 1 : 0;
        }
        $limit = $this->entitlements->limit(Entitlements::USERS_MAX);
        if ($used >= $limit) {
            throw new DomainRuleException(
                'limit_reached',
                'The account has reached its staff limit.',
                ['key' => Entitlements::USERS_MAX, 'limit' => $limit]
            );
        }
    }
}
