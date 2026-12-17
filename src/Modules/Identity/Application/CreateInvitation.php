<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\InvitationToken;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;
use RentalManager\Modules\Identity\Domain\Role;

/**
 * Whoever manages users invites managers or accountants (T12.3) by email and/or mobile, never above their own role.
 * Renter invitations need a renter record and arrive with the Renters module (Phase 3). The token is shown once;
 * the owner shares the link themselves (DOMAIN §4, D1).
 */
final class CreateInvitation
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly InvitationStore $invitations,
        private readonly Clock $clock,
        private readonly AccountContext $context,
        private readonly StaffQuota $quota
    ) {
    }

    public function __invoke(string $role, string $email, string $mobile): IssuedInvitation
    {
        $errors = [];
        $wanted = Role::tryFrom($role);
        if ($wanted !== Role::Manager && $wanted !== Role::Accountant) {
            $errors['role'] = 'unsupported';
        }
        $normalizedEmail = $email === '' ? null : LoginIdentifier::email($email);
        $normalizedMobile = $mobile === '' ? null : LoginIdentifier::mobile($mobile);
        if ($email !== '' && $normalizedEmail === null) {
            $errors['email'] = 'invalid';
        }
        if ($mobile !== '' && $normalizedMobile === null) {
            $errors['mobile'] = 'invalid';
        }
        if ($email === '' && $mobile === '') {
            $errors['contact'] = 'required';
        }
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        $own = Role::tryFrom($this->context->role);
        if ($own === null || $wanted === null || !$own->canGrant($wanted)) {
            throw new PermissionDenied('permission_denied', 'Cannot invite a role above your own.');
        }
        $token = InvitationToken::generate();
        $expires = $this->clock->now()->modify('+' . InvitationToken::TTL_DAYS . ' days');
        $invitation = $this->work->run(function () use ($role, $normalizedEmail, $normalizedMobile, $token, $expires) {
            $this->quota->reserve($this->clock->now());
            $invitation = $this->invitations->add(
                $role,
                null,
                $normalizedEmail,
                $normalizedMobile,
                InvitationToken::hash($token),
                $expires
            );
            $this->audit->record('invitation.created', 'invitation', $invitation->id, [], [
                'public_id' => $invitation->publicId, 'role' => $role, 'status' => 'pending',
                'expires_at' => $expires->format('Y-m-d H:i:s'),
            ]);
            return $invitation;
        });
        return new IssuedInvitation($invitation, $token);
    }
}
