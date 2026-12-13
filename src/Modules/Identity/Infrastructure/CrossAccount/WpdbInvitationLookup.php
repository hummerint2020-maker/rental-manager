<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure\CrossAccount;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\CrossAccount;
use RentalManager\Modules\Identity\Application\InvitationLookup;
use RentalManager\Modules\Identity\Domain\Invitation;
use RentalManager\Modules\Identity\Infrastructure\InvitationRows;

/** Finds which account an invitation token belongs to; the token hash is the only key it accepts. */
final class WpdbInvitationLookup implements InvitationLookup, CrossAccount
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    public function byTokenHash(string $tokenHash): ?Invitation
    {
        $row = $this->db->fetchRow(
            'SELECT ' . InvitationRows::COLUMNS . ' FROM %i WHERE token_hash = %s',
            $this->table,
            $tokenHash
        );
        return $row === null ? null : InvitationRows::invitation($row);
    }
}
