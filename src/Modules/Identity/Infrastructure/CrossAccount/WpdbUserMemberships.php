<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure\CrossAccount;

use InvalidArgumentException;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\CrossAccount;
use RentalManager\Modules\Identity\Api\ActiveMembership;
use RentalManager\Modules\Identity\Api\UserMemberships;

/**
 * Reads memberships by user across accounts. Only the account resolver (for the signed-in user, before
 * any account context exists) and session ending after a membership removal may use it.
 */
final class WpdbUserMemberships implements UserMemberships, CrossAccount
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    public function active(int $userId): array
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('Memberships are read for a signed-in user only.');
        }
        $rows = $this->db->fetchAll(
            'SELECT account_id, id, public_id, role, renter_id FROM %i WHERE user_id = %d AND status = %s '
                . 'ORDER BY account_id',
            $this->table,
            $userId,
            'active'
        );
        return array_map(static fn (array $row): ActiveMembership => new ActiveMembership(
            (int) $row['account_id'],
            (int) $row['id'],
            (string) $row['public_id'],
            (string) $row['role'],
            $row['renter_id'] === null ? null : (int) $row['renter_id']
        ), $rows);
    }
}
