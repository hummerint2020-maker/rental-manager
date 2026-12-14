<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use DateTimeImmutable;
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
use RentalManager\Modules\Identity\Domain\Membership;
use RentalManager\Modules\Identity\Domain\MembershipKey;
use RuntimeException;

final class WpdbMemberships extends TenantRepository implements Memberships, MembershipStore
{
    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Clock $clock,
        private readonly Ulid $ids
    ) {
        parent::__construct($db, $context);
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

    public function findByUser(int $userId): ?Membership
    {
        $row = $this->db->fetchRow(
            'SELECT id, public_id, user_id, role, status FROM %i WHERE account_id = %d AND user_id = %d',
            $this->table,
            $this->context->accountId,
            $userId
        );
        return $row === null ? null : self::membership($row);
    }

    public function reactivate(Membership $membership, string $role, ?int $renterId, DateTimeImmutable $now): void
    {
        $changed = $this->db->execute(
            'UPDATE %i SET status = %s, role = %s, renter_id = NULLIF(%d, 0), updated_at = %s '
                . 'WHERE account_id = %d AND id = %d AND status = %s',
            $this->table,
            'active',
            $role,
            $renterId ?? 0,
            $now->format('Y-m-d H:i:s'),
            $this->context->accountId,
            $membership->id,
            'removed'
        );
        if ($changed !== 1) {
            throw new RuntimeException('The membership could not be reactivated.');
        }
    }

    public function active(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, public_id, user_id, role, status FROM %i WHERE account_id = %d AND status = %s ORDER BY id',
            $this->table,
            $this->context->accountId,
            'active'
        );
        return array_map(self::membership(...), $rows);
    }

    public function changeRole(Membership $membership, string $role, DateTimeImmutable $now): void
    {
        $changed = $this->db->execute(
            'UPDATE %i SET role = %s, updated_at = %s WHERE account_id = %d AND id = %d AND status = %s',
            $this->table,
            $role,
            $now->format('Y-m-d H:i:s'),
            $this->context->accountId,
            $membership->id,
            'active'
        );
        if ($changed !== 1) {
            throw new RuntimeException('The membership role could not be changed.');
        }
    }

    public function activeUserForRenter(int $renterId): ?int
    {
        $userId = $this->db->fetchValue(
            'SELECT user_id FROM %i WHERE account_id = %d AND renter_id = %d AND status = %s LIMIT 1',
            $this->table,
            $this->context->accountId,
            $renterId,
            'active'
        );
        return $userId === null ? null : (int) $userId;
    }

    public function lockActive(string $publicId): ?Membership
    {
        $row = $this->db->fetchRow(
            'SELECT id, public_id, user_id, role, status FROM %i '
                . 'WHERE account_id = %d AND public_id = %s AND status = %s FOR UPDATE',
            $this->table,
            $this->context->accountId,
            $publicId,
            'active'
        );
        return $row === null ? null : self::membership($row);
    }

    /** @param array<string, mixed> $row */
    private static function membership(array $row): Membership
    {
        return new Membership(
            (int) $row['id'],
            (string) $row['public_id'],
            (int) $row['user_id'],
            (string) $row['role'],
            (string) $row['status']
        );
    }

    public function lockActiveOwners(): int
    {
        return count($this->db->fetchAll(
            'SELECT id FROM %i WHERE account_id = %d AND role = %s AND status = %s FOR UPDATE',
            $this->table,
            $this->context->accountId,
            'owner',
            'active'
        ));
    }

    public function markRemoved(Membership $membership, DateTimeImmutable $now): void
    {
        $changed = $this->db->execute(
            'UPDATE %i SET status = %s, updated_at = %s WHERE account_id = %d AND id = %d AND status = %s',
            $this->table,
            'removed',
            $now->format('Y-m-d H:i:s'),
            $this->context->accountId,
            $membership->id,
            'active'
        );
        if ($changed !== 1) {
            throw new RuntimeException('The membership could not be removed.');
        }
    }
}
