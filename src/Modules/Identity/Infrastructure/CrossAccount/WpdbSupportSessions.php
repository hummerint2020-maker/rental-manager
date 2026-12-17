<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure\CrossAccount;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\CrossAccount;
use RentalManager\Modules\Identity\Api\ActiveSupport;
use RentalManager\Modules\Identity\Api\SupportSessions;
use RentalManager\Modules\Identity\Infrastructure\InvitationRows;

/**
 * Reads one user's live support grants across accounts. Only the account resolver uses it, for the signed-in user
 * before any account context exists. The dates decide: a grant past its expiry is never returned.
 */
final class WpdbSupportSessions implements SupportSessions, CrossAccount
{
    private const LIVE = 'admin_user_id = %d AND status = %s AND expires_at > %s';

    public function __construct(
        private readonly Connection $db,
        private readonly string $table,
        private readonly Clock $clock
    ) {
    }

    public function active(int $userId, int $accountId): ?ActiveSupport
    {
        if ($userId < 1) {
            return null;
        }
        $row = $this->db->fetchRow(
            'SELECT account_id, public_id, scope, expires_at FROM %i WHERE account_id = %d AND ' . self::LIVE
                . ' ORDER BY expires_at DESC LIMIT 1',
            $this->table,
            $accountId,
            $userId,
            'approved',
            InvitationRows::time($this->clock->now())
        );
        return $row === null ? null : self::support($row);
    }

    public function forUser(int $userId): array
    {
        if ($userId < 1) {
            return [];
        }
        $rows = $this->db->fetchAll(
            'SELECT account_id, public_id, scope, expires_at FROM %i WHERE ' . self::LIVE
                . ' ORDER BY account_id, expires_at DESC',
            $this->table,
            $userId,
            'approved',
            InvitationRows::time($this->clock->now())
        );
        $live = [];
        foreach ($rows as $row) {
            $live[(int) $row['account_id']] ??= self::support($row);
        }
        return array_values($live);
    }

    /** @param array<string, mixed> $row */
    private static function support(array $row): ActiveSupport
    {
        return new ActiveSupport(
            (int) $row['account_id'],
            (string) $row['public_id'],
            (string) $row['scope'],
            (string) $row['expires_at']
        );
    }
}
