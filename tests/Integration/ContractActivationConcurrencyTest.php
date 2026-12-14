<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Migrations\MigrationCatalog;
use RentalManager\Kernel\Migrations\MigrationSession;
use RentalManager\Modules\Leasing\Application\ContractLifecycle;
use RentalManager\Tests\Support\CommittedDatabaseTestCase;
use RentalManager\Tests\Support\ContractServices;
use RuntimeException;

/**
 * Overlap under concurrency (PLAN T4.3): two drafts on one unit with overlapping dates are activated at the same
 * time. The second session waits on the unit row lock and, once the first commits, sees the overlap; if the first
 * rolls back, the second activates. Exactly one ends up active.
 */
final class ContractActivationConcurrencyTest extends CommittedDatabaseTestCase
{
    private Connection $connection;
    private ContractLifecycle $lifecycle;
    /** @var array<string, string> */
    private array $tables;

    protected function prepareCommittedFixtures(): void
    {
        $this->connection = new Connection($this->db);
        $this->tables = [
            'units' => $this->ownedTable('units'),
            'renters' => $this->ownedTable('renters'),
            'contracts' => $this->ownedTable('contracts'),
            'charges' => $this->ownedTable('charges'),
            'deposit_transfers' => $this->ownedTable('deposit_transfers'),
        ];
        $catalog = MigrationCatalog::load(dirname(__DIR__, 2) . '/migrations');
        $session = new MigrationSession($this->db, $this->migrationPrefix());
        foreach (
            ['0011_create_units', '0012_create_renters', '0014_create_charges', '0015_create_deposit_transfers',
            '0016_create_contracts'] as $id
        ) {
            $session->withLock(static fn () => $catalog[$id]->up($session->schema()));
        }
        $this->lifecycle = ContractServices::lifecycle($this->connection, $this->tables);
    }

    /** @return list<array{bool}> */
    public static function outcomes(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('outcomes')]
    public function testExactlyOneOfTwoOverlappingActivationsWins(bool $rollback): void
    {
        $unit = $this->insert('units', ['name' => 'Flat', 'type' => 'apartment', 'availability_flag' => 'available']);
        $renter = $this->insert('renters', ['party_type' => 'individual', 'full_name' => 'Mona']);
        $first = $this->draft($unit, $renter, '2030-01-01', '2030-12-31');
        $second = $this->draft($unit, $renter, '2030-06-01', '2031-05-31');
        $proc = proc_open(
            [
                PHP_BINARY,
                dirname(__DIR__) . '/Support/contract-activation-worker.php',
                $this->migrationPrefix(),
                $second,
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes
        );
        self::assertIsResource($proc);
        try {
            stream_set_timeout($pipes[1], 15);
            $thread = (int) fgets($pipes[1]);
            self::assertGreaterThan(0, $thread);
            $lifecycle = ContractServices::lifecycle(
                $this->connection,
                $this->tables,
                function () use ($thread, $pipes, $rollback): void {
                    fwrite($pipes[0], "activate\n");
                    fflush($pipes[0]);
                    $this->waitForBlockedLock($thread);
                    if ($rollback) {
                        throw new RuntimeException('Roll back the first activation.');
                    }
                }
            );
            try {
                $lifecycle->activate($first);
                self::assertFalse($rollback);
            } catch (RuntimeException $error) {
                self::assertTrue($rollback);
                self::assertSame('Roll back the first activation.', $error->getMessage());
            }
            self::assertSame($rollback ? "activated\n" : "contract_overlap\n", fgets($pipes[1]));
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            $exit = proc_close($proc);
        }
        self::assertSame(0, $exit);
        $active = $this->connection->fetchAll(
            "SELECT public_id FROM %i WHERE account_id = %d AND status = 'active'",
            $this->tables['contracts'],
            ContractServices::ACCOUNT
        );
        self::assertSame([$rollback ? $second : $first], array_column($active, 'public_id'));
    }

    public function testAnActivationAfterTheFirstCommitSeesTheOverlap(): void
    {
        $unit = $this->insert('units', ['name' => 'Flat', 'type' => 'apartment', 'availability_flag' => 'available']);
        $renter = $this->insert('renters', ['party_type' => 'individual', 'full_name' => 'Mona']);
        $first = $this->draft($unit, $renter, '2030-01-01', '2030-12-31');
        $second = $this->draft($unit, $renter, '2030-12-31', '2031-05-31');
        $this->lifecycle->activate($first);
        try {
            $this->lifecycle->activate($second);
            self::fail('The overlap should be refused.');
        } catch (Conflict $error) {
            self::assertSame('contract_overlap', $error->errorCode());
        }
    }

    private function draft(string $unit, string $renter, string $start, string $end): string
    {
        return $this->lifecycle->create([
            'unit_id' => $unit,
            'renter_id' => $renter,
            'start_date' => $start,
            'end_date' => $end,
            'rent_amount' => 500000,
            'frequency' => 1,
        ])->publicId;
    }

    /** @param array<string, string> $values */
    private function insert(string $table, array $values): string
    {
        $publicId = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->tables[$table], $values + [
            'account_id' => ContractServices::ACCOUNT,
            'public_id' => $publicId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return $publicId;
    }

    private function waitForBlockedLock(int $thread): void
    {
        $deadline = microtime(true) + 10;
        do {
            $query = $this->connection->fetchValue(
                'SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = %d',
                $thread
            );
            if ($query !== null && str_contains($query, 'FOR UPDATE') && str_contains($query, $this->tables['units'])) {
                return;
            }
            usleep(10000);
        } while (microtime(true) < $deadline);
        self::fail('The second activation did not wait on the unit lock.');
    }
}
