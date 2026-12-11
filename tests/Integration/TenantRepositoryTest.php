<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\FixtureSchema;
use RentalManager\Tests\Support\FixtureTenantRepository;
use RentalManager\Tests\Support\TestAccount;
use RentalManager\Tests\Support\World;

final class TenantRepositoryTest extends DatabaseTestCase
{
    public function testTwoLiveScopesIsolateRowsAndNullableWrites(): void
    {
        $world = new World($this->db);
        $root = new Container();
        $connection = new Connection($this->db);
        $table = FixtureSchema::table($this->db, 'renters');
        $root->factory(FixtureTenantRepository::class, static function (Container $scope) use ($connection, $table) {
            $context = $scope->get(AccountContext::class);
            self::assertInstanceOf(AccountContext::class, $context);
            return new FixtureTenantRepository($connection, $context, $table);
        }, Lifetime::Scoped);
        $resolve = static function (TestAccount $account) use ($root): FixtureTenantRepository {
            $scope = $root->scope(new AccountContext(
                $account->id,
                $account->user('owner'),
                $account->memberships['owner'],
                'owner',
                'user'
            ));
            $repo = $scope->get(FixtureTenantRepository::class);
            self::assertInstanceOf(FixtureTenantRepository::class, $repo);
            self::assertSame($repo, $scope->get(FixtureTenantRepository::class));
            return $repo;
        };
        $a = $resolve($world->a);
        $b = $resolve($world->b);
        self::assertNotSame($a, $b);
        self::assertSame(['Renter A'], array_column($a->renters(), 'full_name'));
        self::assertSame(['Renter B'], array_column($b->renters(), 'full_name'));
        self::assertSame(0, $a->clearPortalUser($world->b->renterId));
        self::assertNotNull($b->renters()[0]['portal_user_id']);
        self::assertSame(1, $a->clearPortalUser($world->a->renterId));
        self::assertNull($a->renters()[0]['portal_user_id']);
        self::assertSame(1, $a->addRenter('01ABCDEFGHJKMNPQRSTVWXYZ00'));
        self::assertCount(2, $a->renters());
        self::assertSame(['Renter B'], array_column($b->renters(), 'full_name'));
    }
}
