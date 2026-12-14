<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Leasing\Api\Query\RenterContracts;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;
use RentalManager\Modules\Leasing\Application\AmendmentStore;
use RentalManager\Modules\Leasing\Application\ContractLifecycle;
use RentalManager\Modules\Leasing\Application\ContractStore;
use RentalManager\Modules\Leasing\Application\OpeningStore;
use RentalManager\Modules\Leasing\Infrastructure\ContractQueries;
use RentalManager\Modules\Leasing\Infrastructure\WpdbAmendments;
use RentalManager\Modules\Leasing\Infrastructure\WpdbContracts;
use RentalManager\Modules\Leasing\Infrastructure\WpdbOpenings;

return new ModuleDefinition('Leasing', static function (Container $root): void {
    $root->factory(ContractStore::class, static function (Container $scope): ContractStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbContracts($connection, $context, $prefix->table('contracts'), $ids);
    }, Lifetime::Scoped);
    $root->factory(OpeningStore::class, static function (Container $scope): OpeningStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbOpenings($connection, $context, $prefix->table('contract_openings'));
    }, Lifetime::Scoped);
    $root->factory(AmendmentStore::class, static function (Container $scope): AmendmentStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbAmendments($connection, $context, $prefix->table('contract_amendments'), $ids);
    }, Lifetime::Scoped);
    $root->set(ContractQueries::class, ContractQueries::class, Lifetime::Scoped);
    $root->factory(
        UnitOccupancy::class,
        static fn (Container $scope): object => $scope->get(ContractQueries::class),
        Lifetime::Scoped
    );
    $root->factory(
        RenterContracts::class,
        static fn (Container $scope): object => $scope->get(ContractQueries::class),
        Lifetime::Scoped
    );
    $root->set(ContractLifecycle::class, ContractLifecycle::class, Lifetime::Scoped);
});
