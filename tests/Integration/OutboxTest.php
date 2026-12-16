<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use ArrayObject;
use Closure;
use DateTimeImmutable;
use LogicException;
use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Jobs\JobRunner;
use RentalManager\Kernel\Migrations\MigrationCatalog;
use RentalManager\Kernel\Migrations\MigrationSession;
use RentalManager\Kernel\Outbox\BufferedEventRecorder;
use RentalManager\Kernel\Outbox\EventListener;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Outbox\ListenerRegistry;
use RentalManager\Kernel\Outbox\OutboxRepository;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Infrastructure\CrossAccount\DueOutboxEvents;
use RentalManager\Tests\Support\CommittedDatabaseTestCase;
use RuntimeException;
use wpdb;

final class OutboxTest extends CommittedDatabaseTestCase
{
    private Connection $connection;
    private Clock $clock;
    private string $table;
    private Container $root;

    protected function prepareCommittedFixtures(): void
    {
        $this->connection = new Connection($this->db);
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-01T10:00:00Z'));
        $this->table = $this->ownedTable('outbox');
        $migration = MigrationCatalog::load(dirname(__DIR__, 2) . '/migrations')['0002_create_outbox'];
        $session = new MigrationSession($this->db, $this->migrationPrefix());
        $session->withLock(static fn () => $migration->up($session->schema()));
        $this->root = new Container();
        AuditServices::register($this->root);
        $this->root->set(Clock::class, $this->clock);
        $this->root->set(Connection::class, $this->connection);
        $this->root->factory(OutboxRepository::class, function (Container $scope): OutboxRepository {
            $context = $scope->get(AccountContext::class);
            self::assertInstanceOf(AccountContext::class, $context);
            return $this->repository($this->connection, $context);
        }, Lifetime::Scoped);
    }

    public function testOtherSessionCanOnlyDiscoverCommittedEvents(): void
    {
        $client = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        try {
            $due = new DueOutboxEvents(new Connection($client), $this->clock, $this->table);
            $repository = $this->repository($this->connection, $this->context(10));
            $flags = new ArrayObject(['commit' => false]);
            $flush = static function (array $events) use ($repository, $due, $flags): void {
                $repository->append($events, new ListenerRegistry([]));
                self::assertSame([], $due->nextBatch());
                if (!$flags['commit']) {
                    throw new LogicException('roll back');
                }
            };
            $work = new TransactionalUnitOfWork($this->connection, $flush);
            $recorder = new BufferedEventRecorder($work, new Ulid($this->clock), $this->context(10));
            try {
                $work->run(static fn () => $recorder->record('event.one', []));
                self::fail('Expected rollback.');
            } catch (LogicException $error) {
                self::assertSame('roll back', $error->getMessage());
            }
            self::assertSame([], $due->nextBatch());
            $flags['commit'] = true;
            $work->run(static fn () => $recorder->record('event.two', []));
            self::assertSame([10], array_column($due->nextBatch(), 'account_id'));
        } finally {
            $client->close();
        }
    }

    public function testFailedListenerRetriesInAFreshScopeAndPreservesEarlierAcknowledgements(): void
    {
        /** @var ArrayObject<int, array{string, AccountContext, string}> $calls */
        $calls = new ArrayObject();
        $attempts = 0;
        $this->listen('first', static function (AccountContext $ctx, string $id) use (&$calls): void {
            $calls[] = ['first', $ctx, $id];
        });
        $this->listen('second', static function (AccountContext $ctx, string $id) use (&$calls, &$attempts): void {
            $calls[] = ['second', $ctx, $id];
            if (++$attempts === 1) {
                throw new RuntimeException('Transient listener failure');
            }
        });
        $this->registry(['first', 'second']);
        $publicId = $this->record(10);
        $this->record(20);
        $due = new DueOutboxEvents($this->connection, $this->clock, $this->table);
        [$first, $second] = $due->nextBatch();
        $runner = new JobRunner($this->root);
        $runner->run(['account_id' => 20, 'event_id' => $first['event_id']]);
        self::assertCount(0, $calls);
        $runner->run($first);
        $runner->run($first);
        self::assertSame('2026-12-01 10:01:00', $this->state($publicId)['available_at']);
        self::assertSame([$second], $due->nextBatch());
        $runner->run($second);
        $this->makeDue($publicId);
        $runner->run($first);
        self::assertSame(['first', 'second', 'first', 'second', 'second'], array_column($calls->getArrayCopy(), 0));
        self::assertSame($publicId, $calls[4][2]);
        self::assertSame(10, $calls[4][1]->accountId);
        self::assertSame('job', $calls[4][1]->actorType);
        self::assertSame(20, $calls[2][1]->accountId);
        self::assertNotSame($calls[1][1], $calls[4][1]);
        self::assertSame('delivered', $this->state($publicId)['status']);
        self::assertSame([], $due->nextBatch());
    }

    public function testLiveWorkerExcludesSecondSessionEvenAfterItsLeaseDeadline(): void
    {
        $calls = 0;
        $client = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        try {
            $other = $this->repository(new Connection($client), $this->context(10));
            $this->listen('one', function (AccountContext $context, string $publicId) use ($other, &$calls): void {
                ++$calls;
                $this->makeDue($publicId);
                $id = (int) $this->state($publicId)['id'];
                $other->deliver($id, static function () use (&$calls): void {
                    ++$calls;
                });
            });
            $this->registry(['one']);
            $publicId = $this->record(10);
            $job = ['account_id' => 10, 'event_id' => (int) $this->state($publicId)['id']];
            (new JobRunner($this->root))->run($job);
            self::assertSame(1, $calls);
            self::assertSame('delivered', $this->state($publicId)['status']);
        } finally {
            $client->close();
        }
    }

    public function testDeadLetterAfterFiveFailuresAndDiscoveryBatchIsBounded(): void
    {
        $this->listen('fail', static fn () => throw new RuntimeException('private listener failure'));
        $this->registry(['fail']);
        $id = $this->record(10);
        $runner = new JobRunner($this->root);
        $job = ['account_id' => 10, 'event_id' => (int) $this->state($id)['id']];
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->makeDue($id);
            $runner->run($job);
            self::assertSame((string) $attempt, $this->state($id)['attempts']);
        }
        self::assertSame('dead', $this->state($id)['status']);
        $this->record(20, 51);
        $due = new DueOutboxEvents($this->connection, $this->clock, $this->table);
        self::assertCount(50, $due->nextBatch());
        self::assertNotContains($job, $due->nextBatch());
    }

    private function repository(Connection $db, AccountContext $context): OutboxRepository
    {
        return new OutboxRepository($db, $context, $this->table, $this->clock);
    }

    private function context(int $account): AccountContext
    {
        return new AccountContext($account, null, null, 'system', 'job');
    }

    /** @param list<string> $ids */
    private function registry(array $ids): void
    {
        $bindings = array_map(static fn (string $id): array => ['event' => 'sample', 'service' => $id], $ids);
        $module = new ModuleDefinition('Test', listeners: $bindings);
        $this->root->set(ListenerRegistry::class, new ListenerRegistry(['Test' => $module]));
    }

    private function listen(string $id, Closure $action): void
    {
        $this->root->factory($id, static function (Container $scope) use ($action): EventListener {
            $context = $scope->get(AccountContext::class);
            self::assertInstanceOf(AccountContext::class, $context);
            return new class ($context, $action) implements EventListener {
                public function __construct(private readonly AccountContext $ctx, private readonly Closure $action)
                {
                }

                public function handle(string $eventId, string $name, array $payload): void
                {
                    ($this->action)($this->ctx, $eventId, $name, $payload);
                }
            };
        }, Lifetime::Scoped);
    }

    private function record(int $accountId, int $count = 1): string
    {
        $scope = $this->root->scope($this->context($accountId));
        $work = $scope->get(UnitOfWork::class);
        $recorder = $scope->get(EventRecorder::class);
        self::assertInstanceOf(UnitOfWork::class, $work);
        self::assertInstanceOf(EventRecorder::class, $recorder);
        return $work->run(static function () use ($recorder, $count): string {
            $id = '';
            for ($i = 0; $i < $count; ++$i) {
                $id = $recorder->record('sample', ['example' => true]);
            }
            return $id;
        });
    }

    /** @return array<string, mixed> */
    private function state(string $publicId): array
    {
        $row = $this->connection->fetchRow('SELECT * FROM %i WHERE public_id = %s', $this->table, $publicId);
        self::assertNotNull($row);
        return $row;
    }

    private function makeDue(string $publicId): void
    {
        $this->connection->execute(
            'UPDATE %i SET available_at = %s WHERE public_id = %s',
            $this->table,
            '2000-01-01 00:00:00',
            $publicId
        );
    }
}
