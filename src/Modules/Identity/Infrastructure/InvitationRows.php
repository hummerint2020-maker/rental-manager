<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Modules\Identity\Domain\Invitation;

/** Maps rm_invitations rows (UTC DATETIME columns) to Invitation. */
final class InvitationRows
{
    public const COLUMNS = 'id, public_id, account_id, role, renter_id, email, mobile, status, expires_at, created_at';

    /** @param array<string, mixed> $row */
    public static function invitation(array $row): Invitation
    {
        $utc = new DateTimeZone('UTC');
        return new Invitation(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['account_id'],
            (string) $row['role'],
            $row['renter_id'] === null ? null : (int) $row['renter_id'],
            $row['email'] === null ? null : (string) $row['email'],
            $row['mobile'] === null ? null : (string) $row['mobile'],
            (string) $row['status'],
            new DateTimeImmutable((string) $row['expires_at'], $utc),
            new DateTimeImmutable((string) $row['created_at'], $utc)
        );
    }

    public static function time(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
