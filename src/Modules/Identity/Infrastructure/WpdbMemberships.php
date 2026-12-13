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
use RentalManager\Modules\Identity\Application\MembershipStore;
use RentalManager\Modules\Identity\Domain\MembershipKey;
use RuntimeException;

final class WpdbMemberships extends TenantRepository implements Memberships, MembershipStore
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
        if ($this->isMember($userId)) {
            throw new Conflict('membership_exists', 'This user already belongs to the account.');
        }
        $key = $this->add($userId, 'owner', null);
        return new MembershipRef($key->id, $key->publicId);
    }

    public function isMember(int $userId): bool
    {
        return $this->select($this->table, ['user_id' => $userId]) !== [];
    }

    public function add(int $userId, string $role, ?int $renterId): MembershipKey
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('A membership needs a WordPress user.');
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $publicId = $this->ids->generate();
        $this->insert($this->table, [
            'public_id' => $publicId,
            'user_id' => $userId,
            'role' => $role,
            'status' => 'active',
            'renter_id' => $renterId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $row = $this->select($this->table, ['public_id' => $publicId])[0] ?? null;
        if ($row === null) {
            throw new RuntimeException('The new membership could not be read back.');
        }
        return new MembershipKey((int) $row['id'], $publicId);
    }
}
