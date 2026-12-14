<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Modules\Identity\Domain\MembershipKey;

/**
 * Last step of accepting, in the invitation's account scope: lock the invitation, add the membership and
 * mark the invitation accepted in one unit of work, so a token is used at most once.
 */
final class CompleteInvitation
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly InvitationStore $invitations,
        private readonly MembershipStore $memberships,
        private readonly Clock $clock
    ) {
    }

    public function __invoke(string $tokenHash, int $userId): MembershipKey
    {
        return $this->work->run(function () use ($tokenHash, $userId): MembershipKey {
            $now = $this->clock->now();
            $invitation = $this->invitations->lockPending($tokenHash);
            if ($invitation === null || !$invitation->isUsable($now)) {
                throw new NotFound('invitation_invalid', 'The invitation is unknown, used, revoked or expired.');
            }
            $renterId = $invitation->renterId;
            if ($renterId !== null && $this->memberships->activeUserForRenter($renterId) !== null) {
                // One portal user per renter record: a second accepted link would share one renter's data.
                throw new Conflict('renter_already_linked', 'This renter already has portal access.');
            }
            $existing = $this->memberships->findByUser($userId);
            if ($existing !== null && $existing->status === 'active') {
                throw new Conflict('already_member', 'The user already belongs to this account.');
            }
            if ($existing !== null) {
                // (account_id, user_id) is unique: a removed member who is invited again gets their row back.
                $this->memberships->reactivate($existing, $invitation->role, $invitation->renterId, $now);
                $membership = new MembershipKey($existing->id, $existing->publicId);
            } else {
                $membership = $this->memberships->add($userId, $invitation->role, $invitation->renterId);
            }
            $this->invitations->markAccepted($invitation, $userId, $now);
            $this->audit->record(
                'invitation.accepted',
                'invitation',
                $invitation->id,
                ['status' => 'pending'],
                ['status' => 'accepted', 'accepted_user_id' => $userId]
            );
            $this->audit->record(
                $existing === null ? 'membership.created' : 'membership.reactivated',
                'membership',
                $membership->id,
                $existing === null ? [] : ['status' => $existing->status, 'role' => $existing->role],
                [
                    'public_id' => $membership->publicId, 'user_id' => $userId, 'role' => $invitation->role,
                    'status' => 'active',
                ]
            );
            return $membership;
        });
    }
}
