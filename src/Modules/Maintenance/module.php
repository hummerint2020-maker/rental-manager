<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Maintenance\Application\MaintenanceReads;
use RentalManager\Modules\Maintenance\Application\MaintenanceRequests;
use RentalManager\Modules\Maintenance\Application\MaintenanceStore;
use RentalManager\Modules\Maintenance\Infrastructure\WpdbMaintenance;
use RentalManager\Modules\Maintenance\Presentation\MaintenanceController;

$id = '(?P<id>[^/]+)';
$step = static fn (string $action): Route => new Route(
    'POST',
    '/maintenance/' . $id . '/' . $action,
    MaintenanceController::class,
    $action,
    'maintenance.manage',
    idempotent: true
);

return new ModuleDefinition('Maintenance', static function (Container $root): void {
    $root->factory(MaintenanceStore::class, static function (Container $scope): MaintenanceStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbMaintenance(
            $connection,
            $context,
            $prefix->table('maintenance_requests'),
            $prefix->table('maintenance_updates'),
            $ids
        );
    }, Lifetime::Scoped);
    foreach ([MaintenanceRequests::class, MaintenanceReads::class, MaintenanceController::class] as $service) {
        $root->set($service, $service, Lifetime::Scoped);
    }
}, routes: [
    new Route('GET', '/maintenance', MaintenanceController::class, 'index', 'maintenance.view'),
    new Route('POST', '/maintenance', MaintenanceController::class, 'store', 'maintenance.create', idempotent: true),
    new Route('GET', '/maintenance-options', MaintenanceController::class, 'options', 'maintenance.view'),
    new Route('GET', '/maintenance/' . $id, MaintenanceController::class, 'show', 'maintenance.view'),
    new Route(
        'POST',
        '/maintenance/' . $id . '/updates',
        MaintenanceController::class,
        'comment',
        'maintenance.create',
        idempotent: true
    ),
    $step('assign'),
    $step('start'),
    $step('resolve'),
    $step('close'),
    $step('cancel'),
]);
