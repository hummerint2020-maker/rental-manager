<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\Role;

/**
 * Moves a staff member between owner and manager (DOMAIN §2): nobody changes their own role, nobody grants or
 * touches a role above their own, and the last active owner cannot be demoted. Renter memberships belong to a
 * renter record and keep their role.
 */
final class ChangeMemberRole
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly MembershipStore $memberships,
        private readonly Clock $clock,
        private readonly AccountContext $context
    ) {
    }

    public function __invoke(string $publicId, string $role): void
    {
        $target = Role::tryFrom($role);
        if ($target === null || $target === Role::Renter) {
            throw ValidationFailed::fields(['role' => 'invalid']);
        }
        $own = Role::tryFrom($this->context->role);
        $this->work->run(function () use ($publicId, $target, $own): void {
            $membership = $this->memberships->lockActive($publicId);
            if ($membership === null) {
                throw new NotFound('not_found', 'Unknown membership.');
            }
            if ($membership->userId === $this->context->userId) {
                throw new DomainRuleException('own_role', 'You cannot change your own role.');
            }
            $current = Role::tryFrom($membership->role);
            if ($current === null || $current === Role::Renter) {
                throw new DomainRuleException('role_change_not_allowed', 'Renter memberships keep their role.');
            }
            if ($own === null || !$own->canGrant($target) || !$own->canGrant($current)) {
                throw new PermissionDenied('permission_denied', 'Cannot change a role above your own.');
            }
            if ($current === $target) {
                return;
            }
            if ($current === Role::Owner && $this->memberships->lockActiveOwners() <= 1) {
                throw new DomainRuleException('last_owner', 'The last active owner cannot be demoted.');
            }
            $this->memberships->changeRole($membership, $target->value, $this->clock->now());
            $this->audit->record(
                'membership.role_changed',
                'membership',
                $membership->id,
                ['role' => $current->value],
                ['role' => $target->value]
            );
        });
    }
}
