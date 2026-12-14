<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Domain\InvitationToken;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;
use RentalManager\Modules\Identity\Domain\Role;

/**
 * Invites a renter record to the portal (PLAN T3.3, DOMAIN §4). The renter's earlier pending invitations are
 * revoked in the same unit of work, so only the newest link works; a renter that a member already holds cannot
 * be invited again.
 */
final class CreateRenterInvitation
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly InvitationStore $invitations,
        private readonly MembershipStore $memberships,
        private readonly Clock $clock,
        private readonly AccountContext $context
    ) {
    }

    public function __invoke(int $renterId, ?string $email, ?string $mobile): IssuedInvitation
    {
        $email = $email === null ? null : LoginIdentifier::email($email);
        $mobile = $mobile === null ? null : LoginIdentifier::mobile($mobile);
        if ($email === null && $mobile === null) {
            throw ValidationFailed::fields(['contact' => 'required']);
        }
        $own = Role::tryFrom($this->context->role);
        if ($own === null || !$own->canGrant(Role::Renter)) {
            throw new PermissionDenied('permission_denied', 'Cannot invite renters.');
        }
        $token = InvitationToken::generate();
        $invitation = $this->work->run(function () use ($renterId, $email, $mobile, $token) {
            if ($this->memberships->activeUserForRenter($renterId) !== null) {
                throw new Conflict('renter_already_linked', 'This renter already has portal access.');
            }
            $now = $this->clock->now();
            foreach ($this->invitations->pending($now) as $earlier) {
                if ($earlier->renterId === $renterId) {
                    $this->invitations->markRevoked($earlier, $now);
                    $this->audit->record(
                        'invitation.revoked',
                        'invitation',
                        $earlier->id,
                        ['status' => 'pending'],
                        ['status' => 'revoked'],
                        ['reason' => 'replaced']
                    );
                }
            }
            $expires = $now->modify('+' . InvitationToken::TTL_DAYS . ' days');
            $invitation = $this->invitations->add(
                Role::Renter->value,
                $renterId,
                $email,
                $mobile,
                InvitationToken::hash($token),
                $expires
            );
            $this->audit->record('invitation.created', 'invitation', $invitation->id, [], [
                'public_id' => $invitation->publicId, 'role' => Role::Renter->value, 'renter_id' => $renterId,
                'status' => 'pending', 'expires_at' => $expires->format('Y-m-d H:i:s'),
            ]);
            return $invitation;
        });
        return new IssuedInvitation($invitation, $token);
    }
}
