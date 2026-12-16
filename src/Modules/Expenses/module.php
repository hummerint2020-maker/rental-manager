<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Expenses\Api\MaintenanceExpenses;
use RentalManager\Modules\Expenses\Application\ExpenseReads;
use RentalManager\Modules\Expenses\Application\Expenses;
use RentalManager\Modules\Expenses\Application\ExpenseStore;
use RentalManager\Modules\Expenses\Infrastructure\MaintenanceExpenseAdapter;
use RentalManager\Modules\Expenses\Infrastructure\WpdbExpenses;
use RentalManager\Modules\Expenses\Presentation\ExpensesController;

$id = '(?P<id>[^/]+)';

return new ModuleDefinition('Expenses', static function (Container $root): void {
    $root->factory(ExpenseStore::class, static function (Container $scope): ExpenseStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbExpenses($connection, $context, $prefix->table('expenses'), $ids);
    }, Lifetime::Scoped);
    foreach ([Expenses::class, ExpenseReads::class, ExpensesController::class] as $service) {
        $root->set($service, $service, Lifetime::Scoped);
    }
    $root->set(MaintenanceExpenses::class, MaintenanceExpenseAdapter::class, Lifetime::Scoped);
}, routes: [
    new Route('GET', '/expenses', ExpensesController::class, 'index', 'expenses.view'),
    new Route('POST', '/expenses', ExpensesController::class, 'store', 'expenses.manage', idempotent: true),
    new Route('GET', '/expenses/' . $id, ExpensesController::class, 'show', 'expenses.view'),
    new Route('PUT', '/expenses/' . $id, ExpensesController::class, 'update', 'expenses.manage', idempotent: true),
    new Route('DELETE', '/expenses/' . $id, ExpensesController::class, 'destroy', 'expenses.manage', idempotent: true),
    new Route(
        'POST',
        '/expenses/' . $id . '/archive',
        ExpensesController::class,
        'archive',
        'expenses.manage',
        idempotent: true
    ),
    new Route(
        'POST',
        '/expenses/' . $id . '/restore',
        ExpensesController::class,
        'restore',
        'expenses.manage',
        idempotent: true
    ),
]);
