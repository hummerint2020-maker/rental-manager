<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ContainerException;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Db\TenantQuery;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Tenancy\AccountContextHolder;
use RentalManager\Tests\Support\ContainerFixtures\Contract;
use RentalManager\Tests\Support\ContainerFixtures\Defaults;
use RentalManager\Tests\Support\ContainerFixtures\Dependency;
use RentalManager\Tests\Support\FixtureTenantRepository;

final class TenancyTest extends TestCase
{
    private function context(int $account): AccountContext
    {
        return new AccountContext($account, 8, 4, 'owner', 'user');
    }

    public function testHolderNeverFallsBackToAllAccounts(): void
    {
        $this->expectException(LogicException::class);
        (new AccountContextHolder())->current();
    }

    public function testScopedResolutionIsIsolatedAndSingletonsAreShared(): void
    {
        $root = new Container();
        $root->factory(
            'holder',
            static fn (Container $scope) => $scope->get(AccountContextHolder::class),
            Lifetime::Scoped
        );
        $a = $root->scope($this->context(1));
        $b = $a->scope($this->context(2));
        $holder = $a->get('holder');
        self::assertInstanceOf(AccountContextHolder::class, $holder);
        self::assertSame(1, $holder->current()->accountId);
        self::assertSame($holder, $a->get('holder'));
        self::assertNotSame($holder, $b->get('holder'));
        self::assertSame($a->get(Dependency::class), $b->get(Dependency::class));
        $this->expectException(ContainerException::class);
        $root->get('holder');
    }

    public function testUnscopedRepositoryResolutionFailsBeforeItsFactoryGetsContext(): void
    {
        $root = new Container();
        $root->factory('repo', static fn (Container $c) => $c->get(AccountContext::class), Lifetime::Scoped);
        $this->expectException(ContainerException::class);
        $root->get('repo');
    }

    public function testCannotRegisterTenantRepositoryAsASingleton(): void
    {
        $this->expectException(ContainerException::class);
        (new Container())->set('repo', FixtureTenantRepository::class);
    }

    public function testSingletonFactoryCannotCaptureContextThroughTransient(): void
    {
        $root = new Container();
        $root->factory('dependent', static fn (Container $c) => $c->get(AccountContext::class), Lifetime::Transient);
        $root->factory('singleton', static fn (Container $c) => $c->get('dependent'));
        $this->expectException(ContainerException::class);
        $root->scope($this->context(1))->get('singleton');
    }

    public function testRegisteredDependencyWinsOverDefault(): void
    {
        $root = new Container();
        $dependency = new Dependency();
        $root->set(Contract::class, $dependency);
        $consumer = $root->get(Defaults::class);
        self::assertInstanceOf(Defaults::class, $consumer);
        self::assertSame($dependency, $consumer->optional);
    }

    public function testPredicatePresentWithOrWithoutAdditionalFilters(): void
    {
        $query = new TenantQuery('wp_rm_renters', $this->context(10));
        self::assertSame(['SELECT * FROM %i WHERE account_id = %d', ['wp_rm_renters', 10]], $query->select());
        self::assertSame(
            ['SELECT * FROM %i WHERE account_id = %d AND %i = %s', ['wp_rm_renters', 10, 'public_id', 'x']],
            $query->select(['public_id' => 'x'])
        );
        $this->expectException(LogicException::class);
        $query->insert(['account_id' => 99]);
    }

    public function testUpdateCannotMoveRowToAnotherTenant(): void
    {
        $this->expectException(LogicException::class);
        (new TenantQuery('wp_rm_renters', $this->context(10)))->update(['account_id' => 99], 1);
    }

    public function testNullCannotEnterEqualityPredicate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new TenantQuery('wp_rm_renters', $this->context(10)))->select(['portal_user_id' => null]);
    }
}
