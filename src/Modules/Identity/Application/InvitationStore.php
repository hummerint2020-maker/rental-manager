<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;
use RentalManager\Modules\Identity\Domain\Invitation;

/** Port: invitations of the context's account. */
interface InvitationStore
{
    public function add(
        string $role,
        ?int $renterId,
        ?string $email,
        ?string $mobile,
        string $tokenHash,
        DateTimeImmutable $expiresAt
    ): Invitation;

    /** @return list<Invitation> pending and not yet expired, newest first */
    public function pending(DateTimeImmutable $now): array;

    public function find(string $publicId): ?Invitation;

    /** Locks the pending invitation with this token hash in the context's account (inside a unit of work). */
    public function lockPending(string $tokenHash): ?Invitation;

    public function markRevoked(Invitation $invitation, DateTimeImmutable $now): void;

    public function markAccepted(Invitation $invitation, int $userId, DateTimeImmutable $now): void;
}
