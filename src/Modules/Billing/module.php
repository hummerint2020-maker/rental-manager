<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Billing\Api\OpeningBalances;
use RentalManager\Modules\Billing\Application\BillingReads;
use RentalManager\Modules\Billing\Application\ChargeLedger;
use RentalManager\Modules\Billing\Application\ChargeStore;
use RentalManager\Modules\Billing\Application\DepositTransfers;
use RentalManager\Modules\Billing\Application\Ledgers;
use RentalManager\Modules\Billing\Application\Openings;
use RentalManager\Modules\Billing\Application\Parties;
use RentalManager\Modules\Billing\Application\PaymentPosting;
use RentalManager\Modules\Billing\Application\RecordPayment;
use RentalManager\Modules\Billing\Application\TransactionStore;
use RentalManager\Modules\Billing\Infrastructure\ContractCharges;
use RentalManager\Modules\Billing\Infrastructure\ContractOpenings;
use RentalManager\Modules\Billing\Infrastructure\DirectoryParties;
use RentalManager\Modules\Billing\Infrastructure\WpdbCharges;
use RentalManager\Modules\Billing\Infrastructure\WpdbDepositTransfers;
use RentalManager\Modules\Billing\Infrastructure\WpdbTransactions;
use RentalManager\Modules\Billing\Presentation\ChargesController;
use RentalManager\Modules\Billing\Presentation\PaymentsController;

$id = '(?P<id>[^/]+)';

return new ModuleDefinition('Billing', static function (Container $root): void {
    $root->factory(ChargeStore::class, static function (Container $scope): ChargeStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbCharges($connection, $context, $prefix->table('charges'), $ids);
    }, Lifetime::Scoped);
    $root->factory(DepositTransfers::class, static function (Container $scope): DepositTransfers {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbDepositTransfers($connection, $context, $prefix->table('deposit_transfers'));
    }, Lifetime::Scoped);
    $root->factory(TransactionStore::class, static function (Container $scope): TransactionStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbTransactions(
            $connection,
            $context,
            $prefix->table('transactions'),
            $prefix->table('allocations'),
            $ids
        );
    }, Lifetime::Scoped);
    $root->set(ChargeLedger::class, ChargeLedger::class, Lifetime::Scoped);
    $root->set(Ledgers::class, Ledgers::class, Lifetime::Scoped);
    $root->set(Openings::class, Openings::class, Lifetime::Scoped);
    $root->set(ChargeScheduler::class, ContractCharges::class, Lifetime::Scoped);
    $root->set(OpeningBalances::class, ContractOpenings::class, Lifetime::Scoped);
    $root->set(Parties::class, DirectoryParties::class, Lifetime::Scoped);
    $root->set(PaymentPosting::class, PaymentPosting::class, Lifetime::Scoped);
    $root->set(RecordPayment::class, RecordPayment::class, Lifetime::Scoped);
    $root->set(BillingReads::class, BillingReads::class, Lifetime::Scoped);
    $root->set(ChargesController::class, ChargesController::class, Lifetime::Scoped);
    $root->set(PaymentsController::class, PaymentsController::class, Lifetime::Scoped);
}, routes: [
    new Route('GET', '/charges', ChargesController::class, 'index', 'charges.view'),
    new Route('POST', '/payments', PaymentsController::class, 'store', 'payments.approve', idempotent: true),
    new Route('GET', '/payments/' . $id, PaymentsController::class, 'show', 'payments.view'),
    new Route('GET', '/renters/' . $id . '/credit', PaymentsController::class, 'credit', 'payments.view'),
]);
