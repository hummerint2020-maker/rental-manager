<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;

final class FixtureTenantRepository extends TenantRepository
{
    public function __construct(Connection $db, AccountContext $context, private readonly string $table)
    {
        parent::__construct($db, $context);
    }

    /** @return list<array<string, mixed>> */
    public function renters(): array
    {
        return $this->select($this->table);
    }

    public function addRenter(string $publicId): int
    {
        return $this->insert($this->table, ['public_id' => $publicId, 'full_name' => 'New', 'portal_user_id' => null]);
    }

    public function clearPortalUser(int $id): int
    {
        return $this->update($this->table, ['portal_user_id' => null], $id);
    }
}
