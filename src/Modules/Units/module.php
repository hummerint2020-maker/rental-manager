<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Entitlements\UnitsMeter;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Units\Application\ArchiveUnit;
use RentalManager\Modules\Units\Application\CreateUnit;
use RentalManager\Modules\Units\Application\GetUnit;
use RentalManager\Modules\Units\Application\ListUnits;
use RentalManager\Modules\Units\Application\UnitAccess;
use RentalManager\Modules\Units\Application\UnitQuota;
use RentalManager\Modules\Units\Application\UnitStore;
use RentalManager\Modules\Units\Application\UpdateUnit;
use RentalManager\Modules\Units\Api\UnitRegistry;
use RentalManager\Modules\Units\Infrastructure\UnitLookup;
use RentalManager\Modules\Units\Infrastructure\WpdbUnits;
use RentalManager\Modules\Units\Presentation\UnitsController;

$id = '(?P<id>[^/]+)';

return new ModuleDefinition('Units', static function (Container $root): void {
    $root->factory(UnitStore::class, static function (Container $scope): UnitStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbUnits($connection, $context, $prefix->table('units'), $ids);
    }, Lifetime::Scoped);
    $root->factory(UnitRegistry::class, static function (Container $scope): UnitRegistry {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new UnitLookup($connection, $context, $prefix->table('units'));
    }, Lifetime::Scoped);
    foreach (
        [UnitQuota::class, UnitAccess::class, ListUnits::class, GetUnit::class, CreateUnit::class,
        UpdateUnit::class, ArchiveUnit::class, UnitsController::class] as $service
    ) {
        $root->set($service, $service, Lifetime::Scoped);
    }
    $root->set(UnitsMeter::class, UnitQuota::class, Lifetime::Scoped);
}, routes: [
    new Route('GET', '/units', UnitsController::class, 'index', 'units.view'),
    new Route('POST', '/units', UnitsController::class, 'store', 'units.manage'),
    new Route('GET', '/units/' . $id, UnitsController::class, 'show', 'units.view'),
    new Route('PATCH', '/units/' . $id, UnitsController::class, 'update', 'units.manage'),
    new Route('POST', '/units/' . $id . '/archive', UnitsController::class, 'archive', 'units.manage'),
    new Route('POST', '/units/' . $id . '/restore', UnitsController::class, 'restore', 'units.manage'),
]);
