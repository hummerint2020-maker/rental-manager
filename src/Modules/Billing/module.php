<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Http\RateLimit;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Api\ChargeScheduler;
use RentalManager\Modules\Billing\Api\ExpenseCharges;
use RentalManager\Modules\Billing\Api\OpeningBalances;
use RentalManager\Modules\Billing\Application\BillingReads;
use RentalManager\Modules\Billing\Application\ChargeLedger;
use RentalManager\Modules\Billing\Application\ChargeReminders;
use RentalManager\Modules\Billing\Application\LateFeeTerms;
use RentalManager\Modules\Billing\Application\LateFees;
use RentalManager\Modules\Billing\Infrastructure\LeaseLateFeeTerms;
use RentalManager\Modules\Billing\Application\ChargeStore;
use RentalManager\Modules\Billing\Application\DepositChains;
use RentalManager\Modules\Billing\Application\DepositReads;
use RentalManager\Modules\Billing\Application\DepositSettlements;
use RentalManager\Modules\Billing\Application\DepositStore;
use RentalManager\Modules\Billing\Application\DepositTransfers;
use RentalManager\Modules\Billing\Application\Ledgers;
use RentalManager\Modules\Billing\Application\Openings;
use RentalManager\Modules\Billing\Application\Parties;
use RentalManager\Modules\Billing\Application\EventScopes;
use RentalManager\Modules\Billing\Application\PaymentPosting;
use RentalManager\Modules\Billing\Application\ReceiptIssuer;
use RentalManager\Modules\Billing\Application\ReceiptPdfRenderer;
use RentalManager\Modules\Billing\Application\ReceiptPdfs;
use RentalManager\Modules\Billing\Application\ReceiptQrCodes;
use RentalManager\Modules\Billing\Application\ReceiptReads;
use RentalManager\Modules\Billing\Application\ReceiptStore;
use RentalManager\Modules\Billing\Application\ReceiptLinks;
use RentalManager\Modules\Billing\Application\ReceiptVerifications;
use RentalManager\Modules\Billing\Application\ReceiptVerificationStore;
use RentalManager\Modules\Billing\Application\ReceiptVerificationLookup;
use RentalManager\Modules\Billing\Application\VerifyReceipt;
use RentalManager\Modules\Billing\Application\PasswordCheck;
use RentalManager\Modules\Billing\Application\PaymentSubmissions;
use RentalManager\Modules\Billing\Application\RecordPayment;
use RentalManager\Modules\Billing\Application\RefundCredit;
use RentalManager\Modules\Billing\Application\RenterStatements;
use RentalManager\Modules\Billing\Application\ReversePayment;
use RentalManager\Modules\Billing\Application\UseCredit;
use RentalManager\Modules\Billing\Application\ManageCharges;
use RentalManager\Modules\Billing\Application\StaffNames;
use RentalManager\Modules\Billing\Application\StatementStore;
use RentalManager\Modules\Billing\Application\SubmissionDecisions;
use RentalManager\Modules\Billing\Application\SubmissionReads;
use RentalManager\Modules\Billing\Application\SubmissionStore;
use RentalManager\Modules\Billing\Application\TransactionStore;
use RentalManager\Modules\Billing\Infrastructure\ContractCharges;
use RentalManager\Modules\Billing\Infrastructure\ContractOpenings;
use RentalManager\Modules\Billing\Infrastructure\DirectoryParties;
use RentalManager\Modules\Billing\Infrastructure\ExpenseChargeAdapter;
use RentalManager\Modules\Billing\Infrastructure\WpdbCharges;
use RentalManager\Modules\Billing\Infrastructure\WpdbDeposits;
use RentalManager\Modules\Billing\Infrastructure\WpdbDepositTransfers;
use RentalManager\Modules\Billing\Infrastructure\MpdfQrCodes;
use RentalManager\Modules\Billing\Infrastructure\MpdfReceipts;
use RentalManager\Modules\Billing\Infrastructure\WpdbReceipts;
use RentalManager\Modules\Billing\Infrastructure\WpdbReceiptVerifications;
use RentalManager\Modules\Billing\Infrastructure\WpReceiptLinks;
use RentalManager\Modules\Billing\Infrastructure\CrossAccount\WpdbReceiptVerificationLookup;
use RentalManager\Modules\Billing\Infrastructure\WpdbStatements;
use RentalManager\Modules\Billing\Infrastructure\WpdbSubmissions;
use RentalManager\Modules\Billing\Infrastructure\WpPasswordCheck;
use RentalManager\Modules\Billing\Infrastructure\WpStaffNames;
use RentalManager\Modules\Billing\Infrastructure\WpdbTransactions;
use RentalManager\Modules\Billing\Presentation\ChargesController;
use RentalManager\Modules\Billing\Presentation\DepositsController;
use RentalManager\Modules\Billing\Presentation\PaymentsController;
use RentalManager\Modules\Billing\Presentation\ReceiptsController;
use RentalManager\Modules\Billing\Presentation\PublicReceiptsController;
use RentalManager\Modules\Billing\Presentation\StatementsController;
use RentalManager\Modules\Billing\Presentation\SubmissionsController;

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
    $root->factory(ReceiptStore::class, static function (Container $scope): ReceiptStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbReceipts($connection, $context, $prefix->table('receipts'), $ids);
    }, Lifetime::Scoped);
    $root->factory(ReceiptVerificationStore::class, static function (Container $scope): ReceiptVerificationStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbReceiptVerifications($connection, $context, $prefix->table('receipt_verifications'));
    }, Lifetime::Scoped);
    $root->set(ReceiptLinks::class, WpReceiptLinks::class, Lifetime::Scoped);
    $root->set(ReceiptVerifications::class, ReceiptVerifications::class, Lifetime::Scoped);
    $root->factory(ReceiptVerificationLookup::class, static function (Container $scope): ReceiptVerificationLookup {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbReceiptVerificationLookup(
            $connection,
            $prefix->table('receipt_verifications'),
            $prefix->table('receipts')
        );
    });
    $root->set(VerifyReceipt::class, VerifyReceipt::class);
    $root->set(PublicReceiptsController::class, PublicReceiptsController::class);
    $root->set(ChargeLedger::class, ChargeLedger::class, Lifetime::Scoped);
    $root->set(LateFeeTerms::class, LeaseLateFeeTerms::class, Lifetime::Scoped);
    $root->set(LateFees::class, LateFees::class, Lifetime::Scoped);
    $root->set(ChargeReminders::class, ChargeReminders::class, Lifetime::Scoped);
    $root->set(Ledgers::class, Ledgers::class, Lifetime::Scoped);
    $root->set(Openings::class, Openings::class, Lifetime::Scoped);
    $root->set(ChargeScheduler::class, ContractCharges::class, Lifetime::Scoped);
    $root->set(ExpenseCharges::class, ExpenseChargeAdapter::class, Lifetime::Scoped);
    $root->set(OpeningBalances::class, ContractOpenings::class, Lifetime::Scoped);
    $root->set(Parties::class, DirectoryParties::class, Lifetime::Scoped);
    $root->set(StaffNames::class, WpStaffNames::class, Lifetime::Scoped);
    $root->set(ReceiptIssuer::class, ReceiptIssuer::class, Lifetime::Scoped);
    $root->set(ReceiptReads::class, ReceiptReads::class, Lifetime::Scoped);
    $root->set(ReceiptPdfRenderer::class, MpdfReceipts::class, Lifetime::Scoped);
    $root->set(ReceiptQrCodes::class, MpdfQrCodes::class, Lifetime::Scoped);
    $root->set(ReceiptPdfs::class, ReceiptPdfs::class, Lifetime::Scoped);
    $root->set(PaymentPosting::class, PaymentPosting::class, Lifetime::Scoped);
    $root->set(EventScopes::class, EventScopes::class, Lifetime::Scoped);
    $root->set(RecordPayment::class, RecordPayment::class, Lifetime::Scoped);
    $root->set(PasswordCheck::class, WpPasswordCheck::class, Lifetime::Scoped);
    $root->set(ReversePayment::class, ReversePayment::class, Lifetime::Scoped);
    $root->set(UseCredit::class, UseCredit::class, Lifetime::Scoped);
    $root->set(ManageCharges::class, ManageCharges::class, Lifetime::Scoped);
    $root->set(RefundCredit::class, RefundCredit::class, Lifetime::Scoped);
    $root->factory(StatementStore::class, static function (Container $scope): StatementStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new WpdbStatements(
            $connection,
            $context,
            $prefix->table('charges'),
            $prefix->table('transactions'),
            $prefix->table('allocations')
        );
    }, Lifetime::Scoped);
    $root->factory(SubmissionStore::class, static function (Container $scope): SubmissionStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbSubmissions(
            $connection,
            $context,
            $prefix->table('payment_submissions'),
            $prefix->table('submission_items'),
            $prefix->table('submission_events'),
            $prefix->table('transactions'),
            $ids
        );
    }, Lifetime::Scoped);
    $root->set(PaymentSubmissions::class, PaymentSubmissions::class, Lifetime::Scoped);
    $root->set(SubmissionDecisions::class, SubmissionDecisions::class, Lifetime::Scoped);
    $root->set(SubmissionReads::class, SubmissionReads::class, Lifetime::Scoped);
    $root->set(SubmissionsController::class, SubmissionsController::class, Lifetime::Scoped);
    $root->set(RenterStatements::class, RenterStatements::class, Lifetime::Scoped);
    $root->set(StatementsController::class, StatementsController::class, Lifetime::Scoped);
    $root->set(BillingReads::class, BillingReads::class, Lifetime::Scoped);
    $root->set(ChargesController::class, ChargesController::class, Lifetime::Scoped);
    $root->set(PaymentsController::class, PaymentsController::class, Lifetime::Scoped);
    $root->set(ReceiptsController::class, ReceiptsController::class, Lifetime::Scoped);
    $root->factory(DepositStore::class, static function (Container $scope): DepositStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbDeposits(
            $connection,
            $context,
            $prefix->table('deposit_settlements'),
            $prefix->table('deposit_settlement_lines'),
            $prefix->table('charges'),
            $prefix->table('allocations'),
            $prefix->table('transactions'),
            $ids
        );
    }, Lifetime::Scoped);
    $root->set(DepositChains::class, DepositChains::class, Lifetime::Scoped);
    $root->set(DepositSettlements::class, DepositSettlements::class, Lifetime::Scoped);
    $root->set(DepositReads::class, DepositReads::class, Lifetime::Scoped);
    $root->set(DepositsController::class, DepositsController::class, Lifetime::Scoped);
}, routes: [
    new Route('GET', '/charges', ChargesController::class, 'index', 'charges.view'),
    new Route('POST', '/charges', ChargesController::class, 'store', 'charges.manage', idempotent: true),
    new Route(
        'POST',
        '/charges/' . $id . '/waive',
        ChargesController::class,
        'waive',
        'charges.manage',
        idempotent: true
    ),
    new Route('POST', '/payments', PaymentsController::class, 'store', 'payments.approve', idempotent: true),
    new Route('GET', '/payments/' . $id, PaymentsController::class, 'show', 'payments.view'),
    new Route(
        'POST',
        '/payments/' . $id . '/reverse',
        PaymentsController::class,
        'reverse',
        'payments.reverse',
        idempotent: true,
        rateLimit: new RateLimit(10, 60)
    ),
    new Route('GET', '/renters/' . $id . '/credit', PaymentsController::class, 'credit', 'payments.view'),
    new Route('GET', '/renters/' . $id . '/statement', StatementsController::class, 'show', 'payments.view'),
    new Route('GET', '/renters/' . $id . '/statement/csv', StatementsController::class, 'csv', 'payments.view'),
    new Route(
        'GET',
        '/renters/' . $id . '/statement/pdf',
        StatementsController::class,
        'pdf',
        'payments.view',
        rateLimit: new RateLimit(20, 60)
    ),
    new Route(
        'POST',
        '/renters/' . $id . '/credit/allocations',
        PaymentsController::class,
        'allocateCredit',
        'payments.approve',
        idempotent: true
    ),
    new Route(
        'POST',
        '/renters/' . $id . '/credit/refunds',
        PaymentsController::class,
        'refundCredit',
        'payments.approve',
        idempotent: true
    ),
    new Route('GET', '/submissions', SubmissionsController::class, 'index', 'payments.view'),
    new Route(
        'POST',
        '/submissions',
        SubmissionsController::class,
        'store',
        'payments.submit',
        idempotent: true,
        rateLimit: new RateLimit(20, 60)
    ),
    new Route('GET', '/submissions/' . $id, SubmissionsController::class, 'show', 'payments.view'),
    new Route(
        'PUT',
        '/submissions/' . $id,
        SubmissionsController::class,
        'update',
        'payments.submit',
        idempotent: true
    ),
    new Route(
        'POST',
        '/submissions/' . $id . '/withdraw',
        SubmissionsController::class,
        'withdraw',
        'payments.submit',
        idempotent: true
    ),
    new Route(
        'POST',
        '/submissions/' . $id . '/approve',
        SubmissionsController::class,
        'approve',
        'payments.approve',
        idempotent: true
    ),
    new Route(
        'POST',
        '/submissions/' . $id . '/reject',
        SubmissionsController::class,
        'reject',
        'payments.approve',
        idempotent: true
    ),
    new Route(
        'POST',
        '/submissions/' . $id . '/clarify',
        SubmissionsController::class,
        'clarify',
        'payments.approve',
        idempotent: true
    ),
    new Route('GET', '/deposits', DepositsController::class, 'index', 'deposits.view'),
    new Route('GET', '/contracts/' . $id . '/deposit', DepositsController::class, 'contract', 'deposits.view'),
    new Route(
        'POST',
        '/contracts/' . $id . '/deposit-settlement',
        DepositsController::class,
        'open',
        'deposits.manage',
        idempotent: true
    ),
    new Route('GET', '/deposit-settlements/' . $id, DepositsController::class, 'show', 'deposits.view'),
    new Route(
        'PUT',
        '/deposit-settlements/' . $id,
        DepositsController::class,
        'update',
        'deposits.manage',
        idempotent: true
    ),
    new Route(
        'POST',
        '/deposit-settlements/' . $id . '/finalize',
        DepositsController::class,
        'finalize',
        'deposits.manage',
        idempotent: true
    ),
    new Route(
        'POST',
        '/deposit-settlements/' . $id . '/reverse',
        DepositsController::class,
        'reverse',
        'payments.reverse',
        idempotent: true,
        rateLimit: new RateLimit(10, 60)
    ),
    new Route('GET', '/receipts', ReceiptsController::class, 'index', 'receipts.view'),
    new Route('GET', '/receipts/' . $id, ReceiptsController::class, 'show', 'receipts.view'),
    new Route('GET', '/receipts/' . $id . '/pdf', ReceiptsController::class, 'pdf', 'receipts.view'),
    new Route(
        'GET',
        '/public/receipts/verify',
        PublicReceiptsController::class,
        'verify',
        public: true,
        rateLimit: new RateLimit(30, 600)
    ),
], jobs: [
    ['key' => 'billing.late_fees', 'service' => LateFees::class],
    ['key' => 'billing.charge_reminders', 'service' => ChargeReminders::class],
]);
