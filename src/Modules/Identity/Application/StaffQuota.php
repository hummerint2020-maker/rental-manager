<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Entitlements\StaffMeter;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Sequences\Sequences;
use RentalManager\Modules\Identity\Domain\Role;

/**
 * `users.max` (DOMAIN §16) counts owners, managers and accountants. A staff invitation that is still usable holds a
 * seat, so an owner cannot send more invitations than the plan allows. Checked inside the caller's unit of work,
 * under the account's `users.quota` sequence row, so two invitations at once run one after the other.
 */
final class StaffQuota implements StaffMeter
{
    public function __construct(
        private readonly Sequences $locks,
        private readonly MembershipStore $memberships,
        private readonly InvitationStore $invitations,
        private readonly Entitlements $entitlements,
        private readonly Clock $clock
    ) {
    }

    public function reserve(DateTimeImmutable $now): void
    {
        $this->locks->next('users.quota', 'lock');
        $used = $this->seats($now);
        $limit = $this->entitlements->limit(Entitlements::USERS_MAX);
        if ($used >= $limit) {
            throw new DomainRuleException(
                'limit_reached',
                'The account has reached its staff limit.',
                ['key' => Entitlements::USERS_MAX, 'limit' => $limit]
            );
        }
    }

    public function used(): int
    {
        return $this->seats($this->clock->now());
    }

    private function seats(DateTimeImmutable $now): int
    {
        $staff = [Role::Owner->value, Role::Manager->value, Role::Accountant->value];
        $used = 0;
        foreach ($this->memberships->active() as $membership) {
            $used += in_array($membership->role, $staff, true) ? 1 : 0;
        }
        foreach ($this->invitations->pending($now) as $invitation) {
            $used += in_array($invitation->role, $staff, true) ? 1 : 0;
        }
        return $used;
    }
}
