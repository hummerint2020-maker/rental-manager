<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Modules\Identity\Domain\SupportGrant;

/** Maps rm_support_grants rows (UTC DATETIME columns) to SupportGrant. */
final class SupportGrantRows
{
    public const COLUMNS = 'id, public_id, account_id, admin_user_id, scope, hours, reason, status, decided_at, '
        . 'expires_at, revoked_at, created_at';

    /** @param array<string, mixed> $row */
    public static function grant(array $row): SupportGrant
    {
        $utc = new DateTimeZone('UTC');
        $time = static fn (mixed $value): ?DateTimeImmutable => $value === null
            ? null : new DateTimeImmutable((string) $value, $utc);
        return new SupportGrant(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['account_id'],
            (int) $row['admin_user_id'],
            (string) $row['scope'],
            (int) $row['hours'],
            (string) $row['reason'],
            (string) $row['status'],
            $time($row['decided_at']),
            $time($row['expires_at']),
            $time($row['revoked_at']),
            new DateTimeImmutable((string) $row['created_at'], $utc)
        );
    }
}
