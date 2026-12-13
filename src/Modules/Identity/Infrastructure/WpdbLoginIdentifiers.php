<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use DateTimeImmutable;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Modules\Identity\Application\LoginIdentifiers;

/** rm_login_identifiers is a platform table (no account_id): identifiers belong to users, not accounts. */
final class WpdbLoginIdentifiers implements LoginIdentifiers
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    public function userFor(string $value): ?int
    {
        $id = $this->db->fetchValue('SELECT user_id FROM %i WHERE value = %s', $this->table, $value);
        return $id === null ? null : (int) $id;
    }

    public function add(int $userId, string $type, string $value, DateTimeImmutable $now): void
    {
        $this->db->execute(
            'INSERT INTO %i (user_id, type, value, created_at) VALUES (%d, %s, %s, %s)',
            $this->table,
            $userId,
            $type,
            $value,
            InvitationRows::time($now)
        );
    }
}
