<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Api\PayerDirectory;
use RentalManager\Modules\Leasing\Api\Query\RenterContracts;
use RentalManager\Modules\Leasing\Api\Query\UnitOccupancy;
use RentalManager\Modules\Leasing\Application\AmendmentStore;
use RentalManager\Modules\Leasing\Application\ContractLifecycle;
use RentalManager\Modules\Leasing\Application\ContractReads;
use RentalManager\Modules\Leasing\Application\ContractReminders;
use RentalManager\Modules\Leasing\Application\ContractStore;
use RentalManager\Modules\Leasing\Application\OpeningStore;
use RentalManager\Modules\Leasing\Infrastructure\BillingPayers;
use RentalManager\Modules\Leasing\Infrastructure\ContractQueries;
use RentalManager\Modules\Leasing\Infrastructure\WpdbAmendments;
use RentalManager\Modules\Leasing\Infrastructure\WpdbContracts;
use RentalManager\Modules\Leasing\Infrastructure\WpdbOpenings;
use RentalManager\Modules\Leasing\Presentation\ContractsController;

$id = '(?P<id>[^/]+)';
$contract = '/contracts/' . $id;
$controller = ContractsController::class;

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
    $root->set(ContractReads::class, ContractReads::class, Lifetime::Scoped);
    $root->set(ContractsController::class, ContractsController::class, Lifetime::Scoped);
    $root->set(ContractReminders::class, ContractReminders::class, Lifetime::Scoped);
    // Leasing may read both Billing and Renters, so it tells Billing who its renters are.
    $root->set(PayerDirectory::class, BillingPayers::class, Lifetime::Scoped);
}, routes: [
    new Route('GET', '/contracts', $controller, 'index', 'contracts.view'),
    new Route('POST', '/contracts', $controller, 'store', 'contracts.manage'),
    new Route('POST', '/contracts/preview', $controller, 'preview', 'contracts.manage'),
    new Route('GET', $contract, $controller, 'show', 'contracts.view'),
    new Route('PATCH', $contract, $controller, 'update', 'contracts.manage'),
    new Route('GET', $contract . '/schedule', $controller, 'schedule', 'contracts.manage'),
    new Route('PUT', $contract . '/opening-balance', $controller, 'openingBalance', 'contracts.manage'),
    new Route('POST', $contract . '/activate', $controller, 'activate', 'contracts.manage', idempotent: true),
    new Route('POST', $contract . '/terminate', $controller, 'terminate', 'contracts.manage', idempotent: true),
    new Route('POST', $contract . '/amendments', $controller, 'amend', 'contracts.manage', idempotent: true),
    new Route('POST', $contract . '/renew', $controller, 'renew', 'contracts.manage'),
    new Route('POST', $contract . '/close', $controller, 'close', 'contracts.manage'),
    new Route('POST', $contract . '/discard', $controller, 'discard', 'contracts.manage'),
], jobs: [
    ['key' => 'leasing.contract_reminders', 'service' => ContractReminders::class],
]);
