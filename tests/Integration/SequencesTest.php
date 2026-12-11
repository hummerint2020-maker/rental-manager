<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use LogicException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Migrations\MigrationCatalog;
use RentalManager\Kernel\Migrations\MigrationSession;
use RentalManager\Kernel\Sequences\TransactionalSequences;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Tests\Support\CommittedDatabaseTestCase;
use RuntimeException;

final class SequencesTest extends CommittedDatabaseTestCase
{
    private Connection $connection;
    private TransactionalUnitOfWork $work;
    private string $table;

    protected function prepareCommittedFixtures(): void
    {
        $this->connection = new Connection($this->db);
        $this->work = new TransactionalUnitOfWork($this->connection, static function (): void {
        });
        $this->table = $this->ownedTable('sequences');
        $migration = MigrationCatalog::load(dirname(__DIR__, 2) . '/migrations')['0003_create_sequences'];
        $session = new MigrationSession($this->db, $this->migrationPrefix());
        $session->withLock(static fn () => $migration->up($session->schema()));
    }

    public function testCountersAreIsolatedByAccountNameAndPeriod(): void
    {
        $a = $this->allocator(7);
        $b = $this->allocator(8);
        $this->work->run(static function () use ($a, $b): void {
            self::assertSame(1, $a->next('receipt', 2026));
            self::assertSame(1, $a->next('receipt', 2027));
            self::assertSame(1, $a->next('refund', 2026));
            self::assertSame(1, $b->next('receipt', 2026));
            self::assertSame(2, $a->next('receipt', '2026'));
        });
    }

    public function testAllocationOutsideTheOwningUnitOfWorkFailsBeforeWriting(): void
    {
        $seq = $this->allocator(7);
        try {
            $this->connection->transaction(static fn (): int => $seq->next('receipt', 2026));
            self::fail('A transaction from outside the scoped UoW must not authorize allocation.');
        } catch (LogicException $error) {
            self::assertStringContainsString('active database unit of work', $error->getMessage());
        }
        self::assertSame('0', $this->connection->fetchValue('SELECT COUNT(*) FROM %i', $this->table));
    }

    public function testLargestRepresentableNumberIsIssuedOnce(): void
    {
        $seq = $this->allocator(7);
        $this->work->run(static fn (): int => $seq->next('receipt', 2026));
        $this->connection->execute('UPDATE %i SET next_value = %d WHERE account_id = %d', $this->table, PHP_INT_MAX, 7);
        self::assertSame(PHP_INT_MAX, $this->work->run(static fn (): int => $seq->next('receipt', 2026)));
        $this->expectException(OverflowException::class);
        $this->work->run(static fn (): int => $seq->next('receipt', 2026));
    }

    /** @return list<array{bool, bool}> */
    public static function outcomes(): array
    {
        return [[false, false], [true, false], [false, true], [true, true]];
    }

    #[DataProvider('outcomes')]
    public function testWaitingAllocatorObservesCommitOrRollback(bool $rollback, bool $existing): void
    {
        $seq = $this->allocator(7);
        if ($existing) {
            self::assertSame(1, $this->work->run(static fn (): int => $seq->next('receipt', 2026)));
        }
        $first = $existing ? 2 : 1;
        $proc = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/Support/sequence-worker.php', $this->table],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes
        );
        self::assertIsResource($proc);
        try {
            stream_set_timeout($pipes[1], 15);
            $thread = (int) fgets($pipes[1]);
            self::assertGreaterThan(0, $thread);
            try {
                $this->work->run(function () use ($seq, $first, $thread, $pipes, $rollback): void {
                    self::assertSame($first, $seq->next('receipt', 2026));
                    fwrite($pipes[0], "allocate\n");
                    fflush($pipes[0]);
                    $this->waitForCompetingInsert($thread);
                    if ($rollback) {
                        throw new RuntimeException('Roll back owning transaction.');
                    }
                });
            } catch (RuntimeException $error) {
                self::assertTrue($rollback);
                self::assertSame('Roll back owning transaction.', $error->getMessage());
            }
            self::assertSame((string) ($rollback ? $first : $first + 1) . "\n", fgets($pipes[1]));
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            $exit = proc_close($proc);
        }
        self::assertSame(0, $exit);
        self::assertSame($rollback ? $first + 1 : $first + 2, $this->work->run(
            static fn (): int => $seq->next('receipt', 2026)
        ));
    }

    private function waitForCompetingInsert(int $thread): void
    {
        $deadline = microtime(true) + 10;
        do {
            // Both sessions use the same disposable DB user, which can observe its own statements.
            $query = $this->connection->fetchValue(
                'SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = %d',
                $thread
            );
            if ($query !== null && str_starts_with($query, 'INSERT INTO') && str_contains($query, $this->table)) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        self::fail('Second session did not reach allocation while the first transaction held the row lock.');
    }

    private function allocator(int $account): TransactionalSequences
    {
        $context = new AccountContext($account, null, null, 'system', 'job');
        return new TransactionalSequences($this->work, $context, $this->table);
    }
}
