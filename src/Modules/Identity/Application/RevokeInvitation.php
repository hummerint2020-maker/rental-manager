<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\NotFound;

final class RevokeInvitation
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly InvitationStore $invitations,
        private readonly Clock $clock
    ) {
    }

    public function __invoke(string $publicId): void
    {
        $this->work->run(function () use ($publicId): void {
            $invitation = $this->invitations->find($publicId);
            if ($invitation === null) {
                throw new NotFound('not_found', 'Unknown invitation.');
            }
            if ($invitation->status !== 'pending') {
                throw new Conflict('invitation_not_pending', 'Only pending invitations can be revoked.');
            }
            $this->invitations->markRevoked($invitation, $this->clock->now());
            $this->audit->record(
                'invitation.revoked',
                'invitation',
                $invitation->id,
                ['status' => 'pending'],
                ['status' => 'revoked']
            );
        });
    }
}
