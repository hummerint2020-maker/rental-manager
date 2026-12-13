<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use DateTimeImmutable;
use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Application\InvitationStore;
use RentalManager\Modules\Identity\Domain\Invitation;
use RuntimeException;

/** Tenant repository for rm_invitations: every statement binds the context's account_id. */
final class WpdbInvitations implements InvitationStore
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids,
        private readonly Clock $clock
    ) {
    }

    public function add(
        string $role,
        ?int $renterId,
        ?string $email,
        ?string $mobile,
        string $tokenHash,
        DateTimeImmutable $expiresAt
    ): Invitation {
        $publicId = $this->ids->generate();
        $now = InvitationRows::time($this->clock->now());
        $inviter = $this->context->userId ?? throw new LogicException('Invitations need an inviting user.');
        $this->db->execute(
            'INSERT INTO %i (public_id, account_id, role, renter_id, email, mobile, token_hash, status, expires_at, '
                . 'invited_by_user_id, created_at, updated_at) VALUES (%s, %d, %s, '
                . ($renterId === null ? 'NULL' : '%d') . ', '
                . ($email === null ? 'NULL' : '%s') . ', '
                . ($mobile === null ? 'NULL' : '%s') . ', %s, %s, %s, %d, %s, %s)',
            ...array_values(array_filter([
                $this->table, $publicId, $this->context->accountId, $role, $renterId, $email, $mobile, $tokenHash,
                'pending', InvitationRows::time($expiresAt), $inviter, $now, $now,
            ], static fn (int|string|null $value): bool => $value !== null))
        );
        return $this->find($publicId) ?? throw new RuntimeException('The new invitation could not be read back.');
    }

    public function pending(DateTimeImmutable $now): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . InvitationRows::COLUMNS . ' FROM %i WHERE account_id = %d AND status = %s AND expires_at > %s '
                . 'ORDER BY id DESC',
            $this->table,
            $this->context->accountId,
            'pending',
            InvitationRows::time($now)
        );
        return array_map(InvitationRows::invitation(...), $rows);
    }

    public function find(string $publicId): ?Invitation
    {
        $row = $this->db->fetchRow(
            'SELECT ' . InvitationRows::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s',
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : InvitationRows::invitation($row);
    }

    public function lockPending(string $tokenHash): ?Invitation
    {
        $row = $this->db->fetchRow(
            'SELECT ' . InvitationRows::COLUMNS . ' FROM %i WHERE account_id = %d AND token_hash = %s AND status = %s '
                . 'FOR UPDATE',
            $this->table,
            $this->context->accountId,
            $tokenHash,
            'pending'
        );
        return $row === null ? null : InvitationRows::invitation($row);
    }

    public function markRevoked(Invitation $invitation, DateTimeImmutable $now): void
    {
        $this->transition($invitation, 'revoked', 'revoked_at = %s', [InvitationRows::time($now)], $now);
    }

    public function markAccepted(Invitation $invitation, int $userId, DateTimeImmutable $now): void
    {
        $this->transition(
            $invitation,
            'accepted',
            'accepted_at = %s, accepted_user_id = %d',
            [InvitationRows::time($now), $userId],
            $now
        );
    }

    /** @param list<int|string> $values */
    private function transition(
        Invitation $invitation,
        string $status,
        string $assignments,
        array $values,
        DateTimeImmutable $now
    ): void {
        $changed = $this->db->execute(
            'UPDATE %i SET status = %s, ' . $assignments . ', updated_at = %s '
                . 'WHERE account_id = %d AND id = %d AND status = %s',
            $this->table,
            $status,
            ...[...$values, InvitationRows::time($now), $this->context->accountId, $invitation->id, 'pending']
        );
        if ($changed !== 1) {
            throw new LogicException('The invitation was no longer pending.');
        }
    }
}
