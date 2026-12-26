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
use RentalManager\Kernel\Paper\AccountLogos;
use RentalManager\Kernel\Paper\LogoPicture;
use RentalManager\Kernel\Sequences\Sequences;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Application\EventScopes;
use RentalManager\Modules\Billing\Application\Ledgers;
use RentalManager\Modules\Billing\Application\Parties;
use RentalManager\Modules\Billing\Application\PaymentPosting;
use RentalManager\Modules\Billing\Application\ReceiptIssuer;
use RentalManager\Modules\Billing\Application\StaffNames;
use RentalManager\Modules\Billing\Application\SubmissionDecisions;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\Tenancy;
use RentalManager\Modules\Billing\Infrastructure\WpdbCharges;
use RentalManager\Modules\Billing\Infrastructure\WpdbReceipts;
use RentalManager\Modules\Billing\Infrastructure\WpdbSubmissions;
use RentalManager\Modules\Billing\Infrastructure\WpdbTransactions;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\AccountRuleSet;
use RentalManager\Modules\Settings\Api\DocumentIssuer;

/**
 * Builds submission approval (PLAN T6.2) on committed fixture tables, for tests that need a second database
 * session. Renter names, receipt numbers and the account's document settings are stand-ins; everything that
 * touches money is the real code.
 */
final class ApprovalServices
{
    public const ACCOUNT = 9;
    public const APPROVER = 41;
    public const TABLES = [
        'charges', 'transactions', 'allocations', 'receipts', 'payment_submissions', 'submission_items',
        'submission_events',
    ];

    /**
     * @param array<string, string> $tables every name in TABLES
     * @param (callable(): void)|null $whileIssuing runs while the receipt is issued, after the submission was marked
     *     approved and the payment posted, before the unit of work commits
     */
    public static function decisions(
        Connection $db,
        array $tables,
        int $renterId,
        ?callable $whileIssuing = null
    ): SubmissionDecisions {
        foreach (self::TABLES as $name) {
            if (!isset($tables[$name])) {
                throw new \InvalidArgumentException('Missing fixture table ' . $name . '.');
            }
        }
        $clock = new SystemClock();
        $context = new AccountContext(self::ACCOUNT, self::APPROVER, null, 'owner', 'user');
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
        $events = new class implements EventRecorder {
            public function record(string $name, array $payload): string
            {
                return $name;
            }
        };
        $rules = new class implements AccountRules {
            public function current(): AccountRuleSet
            {
                return new AccountRuleSet('Africa/Cairo', 'EGP', RoundingMode::HalfUp, 100, 0);
            }
        };
        $parties = new class ($renterId) implements Parties {
            public function __construct(private readonly int $renterId)
            {
            }

            public function find(string $publicId): ?Party
            {
                return null;
            }

            public function byId(int $renterId): ?Party
            {
                return $renterId === $this->renterId ? new Party($renterId, 'RENTER' . $renterId, 'Mona') : null;
            }

            public function byIds(array $renterIds): array
            {
                $party = $this->byId($this->renterId);
                $wanted = in_array($this->renterId, $renterIds, true);
                return $party !== null && $wanted ? [$this->renterId => $party] : [];
            }

            public function tenancies(array $contractIds): array
            {
                return [];
            }

            public function tenancy(string $contractPublicId): ?Tenancy
            {
                return null;
            }
        };
        $staff = new class ($whileIssuing) implements StaffNames {
            /** @param (callable(): void)|null $hook */
            public function __construct(private $hook)
            {
            }

            public function name(int $userId): ?string
            {
                if ($this->hook !== null) {
                    ($this->hook)();
                }
                return 'Owner';
            }
        };
        $sequences = new class implements Sequences {
            public function next(string $name, string|int $period): int
            {
                return random_int(1, 999999);
            }
        };
        $issuer = new class implements DocumentIssuer {
            public function receiptPrefix(): string
            {
                return 'RCPT-';
            }

            public function displayName(): ?string
            {
                return null;
            }

            public function locale(): string
            {
                return 'ar';
            }
        };
        $ids = new Ulid($clock);
        $charges = new WpdbCharges($db, $context, $tables['charges'], $ids);
        $transactions = new WpdbTransactions($db, $context, $tables['transactions'], $tables['allocations'], $ids);
        $posting = new PaymentPosting(
            new Ledgers($transactions, $charges, $context, $clock),
            new ReceiptIssuer(
                new WpdbReceipts($db, $context, $tables['receipts'], $ids),
                $sequences,
                $issuer,
                $rules,
                $parties,
                $staff,
                $context,
                $audit,
                $events,
                $clock,
                new class implements AccountLogos {
                    public function current(): ?string
                    {
                        return null;
                    }

                    public function picture(?string $id): ?LogoPicture
                    {
                        return null;
                    }
                }
            ),
            $audit,
            $events,
            new EventScopes($parties)
        );
        return new SubmissionDecisions(
            $work,
            new WpdbSubmissions(
                $db,
                $context,
                $tables['payment_submissions'],
                $tables['submission_items'],
                $tables['submission_events'],
                $tables['transactions'],
                $ids
            ),
            $posting,
            $charges,
            $parties,
            $audit,
            $events,
            $context,
            $rules,
            $clock
        );
    }
}
