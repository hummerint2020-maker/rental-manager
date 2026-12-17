<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Infrastructure;

use RentalManager\Kernel\Backup\RestoreFinding;
use RentalManager\Kernel\Backup\RestoreProbe;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Security\FieldKeys;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Renters\Application\RenterSecrets;
use Throwable;

/**
 * Restore check (PLAN T11.3): every sealed renter id number of the account still opens with the keys this site
 * has. A value that does not open means the restored database was sealed with a key that did not come back.
 */
final class SealedIdProbe implements RestoreProbe
{
    private const PAGE = 500;

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table
    ) {
    }

    public function check(): RestoreFinding
    {
        $account = $this->context->accountId;
        $cipher = FieldKeys::sources() === [] ? null : FieldKeys::cipher();
        $checked = 0;
        $problems = [];
        $after = 0;
        do {
            $rows = $this->db->fetchAll(
                'SELECT id, public_id, id_number_enc FROM %i'
                    . ' WHERE account_id = %d AND id > %d AND id_number_enc IS NOT NULL ORDER BY id LIMIT %d',
                $this->table,
                $account,
                $after,
                self::PAGE
            );
            foreach ($rows as $row) {
                $after = (int) $row['id'];
                $checked++;
                try {
                    if ($cipher === null) {
                        throw new \RuntimeException('no key');
                    }
                    $cipher->decrypt((string) $row['id_number_enc'], RenterSecrets::scopeFor($account));
                } catch (Throwable) {
                    $problems[] = sprintf('Renter %s: the id number cannot be opened.', (string) $row['public_id']);
                }
            }
        } while (count($rows) === self::PAGE);
        $label = 'Renter id numbers open with the current key';
        return RestoreFinding::of('renters.sealed_ids', $label, $checked, $problems);
    }
}
