<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use InvalidArgumentException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Application\InitializeAccount;
use RuntimeException;
use Throwable;

/**
 * Creates an account for a System Admin. The account row comes first (its id scopes everything else) with the
 * blocked status "closed"; InitializeAccount then adds settings, the owner membership and the audit entries and
 * flips it to "active" in one unit of work. If that fails, the placeholder row is removed; if even that removal
 * fails, the row stays closed, has no members and is never reachable.
 */
final class AccountProvisioner
{
    public const PENDING_STATUS = 'closed';

    public function __construct(
        private readonly Container $root,
        private readonly Connection $db,
        private readonly string $table,
        private readonly Clock $clock,
        private readonly Ulid $ids
    ) {
    }

    public function create(string $name, int $ownerUserId, int $adminUserId): ProvisionedAccount
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 190 || $ownerUserId < 1 || $adminUserId < 1) {
            throw new InvalidArgumentException('An account needs a name of up to 190 characters and an owner.');
        }
        $publicId = $this->ids->generate();
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO %i (public_id, name, admin_status, created_at, updated_at) VALUES (%s, %s, %s, %s, %s)',
            $this->table,
            $publicId,
            $name,
            self::PENDING_STATUS,
            $now,
            $now
        );
        $id = (int) $this->db->fetchValue('SELECT id FROM %i WHERE public_id = %s', $this->table, $publicId);
        if ($id < 1) {
            throw new RuntimeException('The new account could not be read back.');
        }
        try {
            $scope = $this->root->scope(new AccountContext($id, $adminUserId, null, 'system_admin', 'system_admin'));
            /** @var InitializeAccount $initialize */
            $initialize = $scope->get(InitializeAccount::class);
            $owner = $initialize($name, $publicId, $ownerUserId);
        } catch (Throwable $error) {
            try {
                $this->db->execute(
                    'DELETE FROM %i WHERE id = %d AND admin_status = %s',
                    $this->table,
                    $id,
                    self::PENDING_STATUS
                );
            } catch (Throwable) {
                // The closed placeholder has no members and is unreachable; the original error matters.
            }
            throw $error;
        }
        return new ProvisionedAccount($id, $publicId, $owner->publicId);
    }
}
