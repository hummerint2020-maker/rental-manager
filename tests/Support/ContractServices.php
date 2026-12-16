<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\SystemClock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Money\RoundingMode;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Application\ChargeLedger;
use RentalManager\Modules\Billing\Application\Openings;
use RentalManager\Modules\Billing\Infrastructure\ContractCharges;
use RentalManager\Modules\Billing\Infrastructure\ContractOpenings;
use RentalManager\Modules\Billing\Infrastructure\WpdbCharges;
use RentalManager\Modules\Billing\Infrastructure\WpdbDepositTransfers;
use RentalManager\Modules\Billing\Infrastructure\WpdbTransactions;
use RentalManager\Modules\Leasing\Application\ContractLifecycle;
use RentalManager\Modules\Leasing\Infrastructure\WpdbAmendments;
use RentalManager\Modules\Leasing\Infrastructure\WpdbContracts;
use RentalManager\Modules\Leasing\Infrastructure\WpdbOpenings;
use RentalManager\Modules\Renters\Infrastructure\RenterLookup;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\AccountRuleSet;
use RentalManager\Modules\Units\Infrastructure\UnitLookup;

/** Builds the contract lifecycle on committed fixture tables, for tests that need a second database session. */
final class ContractServices
{
    public const ACCOUNT = 7;
    public const TABLES = [
        'units', 'renters', 'contracts', 'contract_openings', 'contract_amendments', 'charges', 'deposit_transfers',
        'transactions', 'allocations',
    ];

    /**
     * @param array<string, string> $tables every name in TABLES
     * @param (callable(): void)|null $beforeCharges runs during activation, after the overlap check and before the
     *     charges are stored, while the unit row is locked
     */
    public static function lifecycle(Connection $db, array $tables, ?callable $beforeCharges = null): ContractLifecycle
    {
        foreach (self::TABLES as $name) {
            if (!isset($tables[$name])) {
                throw new \InvalidArgumentException('Missing fixture table ' . $name . '.');
            }
        }
        $clock = new SystemClock();
        $context = new AccountContext(self::ACCOUNT, null, null, 'system', 'job');
        $work = new TransactionalUnitOfWork($db, static function (): void {
        });
        $audit = new class implements AuditLog {
            public function record(
                string $action,
                string $entityType,
                int $entityId,
                array $before,
                array $after,
                array $meta = []
            ): void {
            }
        };
        $rules = new class implements AccountRules {
            public function current(): AccountRuleSet
            {
                return new AccountRuleSet('Africa/Cairo', 'EGP', RoundingMode::HalfUp, 100, 0);
            }
        };
        $ids = new Ulid($clock);
        $charges = new WpdbCharges($db, $context, $tables['charges'], $ids);
        $ledger = new ChargeLedger(
            $charges,
            new WpdbDepositTransfers($db, $context, $tables['deposit_transfers']),
            $audit,
            $context,
            $clock
        );
        return new ContractLifecycle(
            $work,
            $audit,
            new WpdbContracts($db, $context, $tables['contracts'], $ids),
            new UnitLookup($db, $context, $tables['units']),
            new RenterLookup($db, $context, $tables['renters']),
            $beforeCharges === null
                ? new ContractCharges($ledger, $charges, $rules)
                : new PausingCharges(new ContractCharges($ledger, $charges, $rules), $beforeCharges),
            new WpdbOpenings($db, $context, $tables['contract_openings']),
            new ContractOpenings(new Openings(
                $charges,
                new WpdbTransactions($db, $context, $tables['transactions'], $tables['allocations'], $ids),
                $audit,
                $context,
                $clock
            )),
            new WpdbAmendments($db, $context, $tables['contract_amendments'], $ids),
            $rules,
            $context,
            $clock,
            new class implements EventRecorder {
                public function record(string $name, array $payload): string
                {
                    return '';
                }
            }
        );
    }
}
