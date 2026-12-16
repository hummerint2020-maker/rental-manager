<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use RentalManager\Kernel\Clock\SystemClock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Migrations\MigrationCatalog;
use RentalManager\Kernel\Migrations\MigrationSession;
use RentalManager\Kernel\Sequences\TransactionalSequences;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Modules\Units\Application\UnitQuota;
use RentalManager\Tests\Support\FixedEntitlements;
use RentalManager\Modules\Units\Domain\UnitDetails;
use RentalManager\Modules\Units\Infrastructure\WpdbUnits;
use RentalManager\Tests\Support\CommittedDatabaseTestCase;
use RuntimeException;

/**
 * `units.max` under concurrency (PLAN T3.2): with a limit of 2 and one unit, the first session takes the last
 * slot while a second session waits on the account's quota lock; the second then sees the new count.
 */
final class UnitQuotaConcurrencyTest extends CommittedDatabaseTestCase
{
    private Connection $connection;
    private TransactionalUnitOfWork $work;
    private WpdbUnits $units;
    private UnitQuota $quota;
    private string $unitsTable;
    private string $sequencesTable;

    protected function prepareCommittedFixtures(): void
    {
        $this->connection = new Connection($this->db);
        $this->work = new TransactionalUnitOfWork($this->connection, static function (): void {
        });
        $this->sequencesTable = $this->ownedTable('sequences');
        $this->unitsTable = $this->ownedTable('units');
        $catalog = MigrationCatalog::load(dirname(__DIR__, 2) . '/migrations');
        $session = new MigrationSession($this->db, $this->migrationPrefix());
        foreach (['0003_create_sequences', '0011_create_units'] as $id) {
            $session->withLock(static fn () => $catalog[$id]->up($session->schema()));
        }
        $context = new AccountContext(7, null, null, 'system', 'job');
        $this->units = new WpdbUnits($this->connection, $context, $this->unitsTable, new Ulid(new SystemClock()));
        $sequences = new TransactionalSequences($this->work, $context, $this->sequencesTable);
        $limit = new FixedEntitlements([Entitlements::UNITS_MAX => 2]);
        $this->quota = new UnitQuota($sequences, $this->units, $limit);
    }

    /** @return list<array{bool}> */
    public static function outcomes(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('outcomes')]
    public function testWaitingCreatorSeesTheCountAfterTheLockIsReleased(bool $rollback): void
    {
        $this->work->run(function (): void {
            $this->quota->reserve();
            $this->units->add($this->details('first'), new DateTimeImmutable());
        });
        $proc = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/Support/unit-quota-worker.php', $this->unitsTable, $this->sequencesTable],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes
        );
        self::assertIsResource($proc);
        try {
            stream_set_timeout($pipes[1], 15);
            $thread = (int) fgets($pipes[1]);
            self::assertGreaterThan(0, $thread);
            try {
                $this->work->run(function () use ($thread, $pipes, $rollback): void {
                    $this->quota->reserve();
                    $this->units->add($this->details('second'), new DateTimeImmutable());
                    fwrite($pipes[0], "create\n");
                    fflush($pipes[0]);
                    $this->waitForBlockedLock($thread);
                    if ($rollback) {
                        throw new RuntimeException('Roll back the first creator.');
                    }
                });
            } catch (RuntimeException $error) {
                self::assertTrue($rollback);
                self::assertSame('Roll back the first creator.', $error->getMessage());
            }
            self::assertSame($rollback ? "created\n" : "limit_reached\n", fgets($pipes[1]));
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            $exit = proc_close($proc);
        }
        self::assertSame(0, $exit);
        $rows = $this->connection->fetchAll(
            'SELECT name FROM %i WHERE account_id = %d ORDER BY id',
            $this->unitsTable,
            7
        );
        self::assertSame($rollback ? ['first', 'worker'] : ['first', 'second'], array_column($rows, 'name'));
    }

    private function details(string $name): UnitDetails
    {
        return new UnitDetails($name, 'apartment', 'available', null, null);
    }

    private function waitForBlockedLock(int $thread): void
    {
        $deadline = microtime(true) + 10;
        do {
            $query = $this->connection->fetchValue(
                'SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = %d',
                $thread
            );
            $waiting = $query !== null && str_starts_with($query, 'INSERT INTO');
            if ($waiting && str_contains($query, $this->sequencesTable)) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        self::fail('The second creator did not wait on the quota lock.');
    }
}
