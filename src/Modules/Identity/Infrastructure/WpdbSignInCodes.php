<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Modules\Identity\Application\SignInCodeStore;
use RentalManager\Modules\Identity\Domain\SignInCode;

/** rm_sign_in_codes is a platform table (no account_id): codes belong to users, like their login identifiers. */
final class WpdbSignInCodes implements SignInCodeStore
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    public function hash(int $userId, string $code): string
    {
        // Keyed with the site's secret salt: six digits are too few to hide behind a plain hash.
        return hash_hmac('sha256', $userId . '|' . $code, wp_salt('auth'));
    }

    public function replace(int $userId, string $hash, DateTimeImmutable $expiresAt, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO %i (user_id, code_hash, attempts, expires_at, used_at, created_at) '
                . 'VALUES (%d, %s, 0, %s, NULL, %s) ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash), '
                . 'attempts = 0, expires_at = VALUES(expires_at), used_at = NULL, created_at = VALUES(created_at)',
            $this->table,
            $userId,
            $hash,
            InvitationRows::time($expiresAt),
            InvitationRows::time($now)
        );
    }

    public function current(int $userId): ?SignInCode
    {
        $row = $this->db->fetchRow(
            'SELECT id, user_id, code_hash, attempts, expires_at, used_at FROM %i WHERE user_id = %d',
            $this->table,
            $userId
        );
        if ($row === null) {
            return null;
        }
        $utc = new DateTimeZone('UTC');
        return new SignInCode(
            (int) $row['id'],
            (int) $row['user_id'],
            (string) $row['code_hash'],
            (int) $row['attempts'],
            new DateTimeImmutable((string) $row['expires_at'], $utc),
            $row['used_at'] === null ? null : new DateTimeImmutable((string) $row['used_at'], $utc)
        );
    }

    public function failed(int $id): void
    {
        $this->db->execute('UPDATE %i SET attempts = attempts + 1 WHERE id = %d', $this->table, $id);
    }

    public function consume(int $id, DateTimeImmutable $now): bool
    {
        return $this->db->execute(
            'UPDATE %i SET used_at = %s WHERE id = %d AND used_at IS NULL',
            $this->table,
            InvitationRows::time($now),
            $id
        ) === 1;
    }
}
