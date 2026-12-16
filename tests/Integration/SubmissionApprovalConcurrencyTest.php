<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Migrations\MigrationCatalog;
use RentalManager\Kernel\Migrations\MigrationSession;
use RentalManager\Tests\Support\ApprovalServices;
use RentalManager\Tests\Support\CommittedDatabaseTestCase;
use RuntimeException;

/**
 * Two approvals of one submission at the same time (PLAN T6.2): the second session waits on the conditional update
 * of the submission row and, once the first commits, finds it no longer pending (409 `submission_not_pending`).
 * One transaction and one receipt result. If the first rolls back, the second approves instead.
 */
final class SubmissionApprovalConcurrencyTest extends CommittedDatabaseTestCase
{
    private const RENTER = 5;

    private Connection $connection;
    /** @var array<string, string> */
    private array $tables;

    protected function prepareCommittedFixtures(): void
    {
        $this->connection = new Connection($this->db);
        $this->tables = [];
        foreach (ApprovalServices::TABLES as $name) {
            $this->tables[$name] = $this->ownedTable($name);
        }
        $catalog = MigrationCatalog::load(dirname(__DIR__, 2) . '/migrations');
        $session = new MigrationSession($this->db, $this->migrationPrefix());
        foreach (
            ['0014_create_charges', '0017_create_transactions', '0018_create_allocations', '0021_create_receipts',
            '0022_create_payment_submissions', '0023_create_submission_items',
            '0024_create_submission_events'] as $id
        ) {
            $session->withLock(static fn () => $catalog[$id]->up($session->schema()));
        }
    }

    /** @return list<array{bool}> */
    public static function outcomes(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('outcomes')]
    public function testTwoApprovalsAtOncePostOnePayment(bool $rollback): void
    {
        $submission = $this->submission();
        $proc = proc_open(
            [
                PHP_BINARY,
                dirname(__DIR__) . '/Support/submission-approval-worker.php',
                $this->migrationPrefix(),
                $submission,
                (string) self::RENTER,
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes
        );
        self::assertIsResource($proc);
        try {
            stream_set_timeout($pipes[1], 15);
            $thread = (int) fgets($pipes[1]);
            self::assertGreaterThan(0, $thread);
            $decisions = ApprovalServices::decisions(
                $this->connection,
                $this->tables,
                self::RENTER,
                function () use ($thread, $pipes, $rollback): void {
                    fwrite($pipes[0], "approve\n");
                    fflush($pipes[0]);
                    $this->waitForBlockedUpdate($thread);
                    if ($rollback) {
                        throw new RuntimeException('Roll back the first approval.');
                    }
                }
            );
            try {
                $decisions->approve($submission, null, null, null);
                self::assertFalse($rollback);
            } catch (RuntimeException $error) {
                self::assertTrue($rollback);
                self::assertSame('Roll back the first approval.', $error->getMessage());
            }
            self::assertSame($rollback ? "approved\n" : "submission_not_pending\n", fgets($pipes[1]));
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            $exit = proc_close($proc);
        }
        self::assertSame(0, $exit);
        self::assertSame(1, $this->rows('transactions'), 'One payment.');
        self::assertSame(1, $this->rows('receipts'), 'One receipt.');
        self::assertSame(1, $this->rows('submission_events', "action = 'approved'"));
        $row = $this->connection->fetchRow(
            'SELECT s.status, s.transaction_id, t.source_submission_id, s.id FROM %i s JOIN %i t'
                . ' ON t.id = s.transaction_id WHERE s.public_id = %s',
            $this->tables['payment_submissions'],
            $this->tables['transactions'],
            $submission
        );
        self::assertNotNull($row);
        self::assertSame(['approved', $row['id']], [$row['status'], $row['source_submission_id']]);
        $paid = $this->connection->fetchValue(
            'SELECT paid_amount_cache FROM %i WHERE account_id = %d',
            $this->tables['charges'],
            ApprovalServices::ACCOUNT
        );
        self::assertSame('300000', $paid, 'The charge was paid once.');
    }

    private function submission(): string
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->tables['charges'], [
            'account_id' => ApprovalServices::ACCOUNT, 'public_id' => self::publicId(), 'renter_id' => self::RENTER,
            'type' => 'utility', 'status' => 'open', 'due_date' => '2026-11-01', 'amount' => 500000,
            'currency' => 'EGP', 'paid_amount_cache' => 0, 'grace_days' => 0, 'created_at' => $now,
            'updated_at' => $now,
        ]);
        $publicId = self::publicId();
        $this->db->insert($this->tables['payment_submissions'], [
            'account_id' => ApprovalServices::ACCOUNT, 'public_id' => $publicId, 'renter_id' => self::RENTER,
            'status' => 'pending', 'claimed_amount' => 300000, 'currency' => 'EGP', 'paid_on' => '2026-11-05',
            'method' => 'instapay', 'reference' => 'IP-1', 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    private function rows(string $table, string $where = '1 = 1'): int
    {
        return (int) $this->connection->fetchValue(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND ' . $where,
            $this->tables[$table],
            ApprovalServices::ACCOUNT
        );
    }

    private static function publicId(): string
    {
        return strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
    }

    private function waitForBlockedUpdate(int $thread): void
    {
        $deadline = microtime(true) + 10;
        do {
            $query = $this->connection->fetchValue(
                'SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = %d',
                $thread
            );
            $table = $this->tables['payment_submissions'];
            if ($query !== null && str_starts_with($query, 'UPDATE') && str_contains($query, $table)) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        self::fail('The second approval did not wait on the submission row.');
    }
}
