<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use InvalidArgumentException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\MembershipRef;
use RentalManager\Modules\Identity\Api\Memberships;
use RuntimeException;

final class WpdbMemberships extends TenantRepository implements Memberships
{
    public function __construct(
        Connection $connection,
        AccountContext $context,
        private readonly string $table,
        private readonly Clock $clock,
        private readonly Ulid $ids
    ) {
        parent::__construct($connection, $context);
    }

    public function addOwner(int $userId): MembershipRef
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('An owner membership needs a WordPress user.');
        }
        if ($this->select($this->table, ['user_id' => $userId]) !== []) {
            throw new Conflict('membership_exists', 'This user already belongs to the account.');
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $publicId = $this->ids->generate();
        $this->insert($this->table, [
            'public_id' => $publicId,
            'user_id' => $userId,
            'role' => 'owner',
            'status' => 'active',
            'renter_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $row = $this->select($this->table, ['public_id' => $publicId])[0] ?? null;
        if ($row === null) {
            throw new RuntimeException('The new membership could not be read back.');
        }
        return new MembershipRef((int) $row['id'], $publicId);
    }
}
