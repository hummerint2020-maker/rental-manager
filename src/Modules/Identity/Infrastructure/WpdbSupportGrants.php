<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use DateTimeImmutable;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Application\SupportGrantStore;
use RentalManager\Modules\Identity\Domain\SupportGrant;
use RuntimeException;

/** Tenant repository for rm_support_grants: every statement binds the context's account_id. */
final class WpdbSupportGrants implements SupportGrantStore
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table,
        private readonly Ulid $ids
    ) {
    }

    public function add(
        int $adminUserId,
        string $scope,
        int $hours,
        string $reason,
        DateTimeImmutable $now
    ): SupportGrant {
        $publicId = $this->ids->generate();
        $time = InvitationRows::time($now);
        $this->db->execute(
            'INSERT INTO %i (account_id, public_id, admin_user_id, scope, hours, reason, status, created_at, '
                . 'updated_at) VALUES (%d, %s, %d, %s, %d, %s, %s, %s, %s)',
            $this->table,
            $this->context->accountId,
            $publicId,
            $adminUserId,
            $scope,
            $hours,
            $reason,
            'pending',
            $time,
            $time
        );
        return $this->lock($publicId) ?? throw new RuntimeException('The new support grant could not be read back.');
    }

    public function lock(string $publicId): ?SupportGrant
    {
        $row = $this->db->fetchRow(
            'SELECT ' . SupportGrantRows::COLUMNS . ' FROM %i WHERE account_id = %d AND public_id = %s FOR UPDATE',
            $this->table,
            $this->context->accountId,
            $publicId
        );
        return $row === null ? null : SupportGrantRows::grant($row);
    }

    public function all(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ' . SupportGrantRows::COLUMNS . ' FROM %i WHERE account_id = %d ORDER BY id DESC LIMIT %d',
            $this->table,
            $this->context->accountId,
            100
        );
        return array_map(SupportGrantRows::grant(...), $rows);
    }

    public function approve(int $grantId, int $ownerId, DateTimeImmutable $now, DateTimeImmutable $expiresAt): void
    {
        $this->db->execute(
            'UPDATE %i SET status = %s, decided_by = %d, decided_at = %s, expires_at = %s, updated_at = %s '
                . 'WHERE account_id = %d AND id = %d',
            $this->table,
            'approved',
            $ownerId,
            InvitationRows::time($now),
            InvitationRows::time($expiresAt),
            InvitationRows::time($now),
            $this->context->accountId,
            $grantId
        );
    }

    public function reject(int $grantId, int $ownerId, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'UPDATE %i SET status = %s, decided_by = %d, decided_at = %s, updated_at = %s '
                . 'WHERE account_id = %d AND id = %d',
            $this->table,
            'rejected',
            $ownerId,
            InvitationRows::time($now),
            InvitationRows::time($now),
            $this->context->accountId,
            $grantId
        );
    }

    public function revoke(int $grantId, int $userId, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'UPDATE %i SET status = %s, revoked_by = %d, revoked_at = %s, updated_at = %s '
                . 'WHERE account_id = %d AND id = %d',
            $this->table,
            'revoked',
            $userId,
            InvitationRows::time($now),
            InvitationRows::time($now),
            $this->context->accountId,
            $grantId
        );
    }
}
