<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use DateTimeImmutable;
use LogicException;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Audit\AuditRequest;
use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\SavepointTransaction;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Tests\Support\DatabaseTestCase;

final class AuditLogTest extends DatabaseTestCase
{
    private Connection $connection;
    private AuditLog $log;
    private UnitOfWork $work;
    private string $table;

    protected function setUp(): void
    {
        parent::setUp();
        $this->table = $this->db->prefix . 'rm_audit_log';
        $this->connection = new Connection($this->db, new SavepointTransaction());
        $root = new Container();
        AuditServices::register($root);
        $root->set(Connection::class, $this->connection);
        $root->set(AuditRequest::class, new AuditRequest('the-request', '2001:db8::1'));
        $root->set(Clock::class, new FrozenClock(new DateTimeImmutable('2026-01-02T13:00:00+03:00')));
        $scope = $root->scope(new AccountContext(123, 321, null, 'manager', 'support', null, 'read_write'));
        $log = $scope->get(AuditLog::class);
        $work = $scope->get(UnitOfWork::class);
        self::assertInstanceOf(AuditLog::class, $log);
        self::assertInstanceOf(UnitOfWork::class, $work);
        $this->log = $log;
        $this->work = $work;
    }

    public function testSuccessfulFlushUsesActorAndRequestFromScope(): void
    {
        $this->work->run(function (): void {
            $this->log->record('unit.rename', 'unit', 5, ['name' => 'A'], ['name' => 'B'], ['actor_user_id' => 99]);
            self::assertSame('0', $this->countEntries());
        });
        $row = $this->connection->fetchRow(
            'SELECT * FROM %i WHERE account_id = %d AND request_id = %s',
            $this->table,
            123,
            'the-request'
        );
        self::assertNotNull($row);
        self::assertSame('321', $row['actor_user_id']);
        self::assertSame('support', $row['actor_type']);
        self::assertSame('123', $row['on_behalf_of_account']);
        self::assertNull($row['membership_id']);
        self::assertSame('2001:db8::1', $row['ip_address']);
        self::assertSame('{"name":{"before":"A","after":"B"}}', $row['diff_json']);
        self::assertSame('2026-01-02 10:00:00', $row['created_at']);
    }

    public function testFailureAfterFirstInsertRollsBackTheRealAuditRow(): void
    {
        try {
            $this->work->run(function (): void {
                $this->log->record('unit.rename', 'unit', 5, [], []);
                // Fail after the first real INSERT during the same pre-commit flush.
                $this->work->recordAudit(['invalid' => true]);
            });
            self::fail('Invalid audit entry should have aborted the transaction.');
        } catch (LogicException $error) {
            self::assertSame('Invalid buffered audit entry.', $error->getMessage());
        }
        self::assertSame('0', $this->countEntries());
    }

    public function testRecordOutsideAUnitOfWorkFails(): void
    {
        $this->expectException(LogicException::class);
        $this->log->record('unit.rename', 'unit', 5, [], []);
    }

    private function countEntries(): ?string
    {
        return $this->connection->fetchValue(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND request_id = %s',
            $this->table,
            123,
            'the-request'
        );
    }
}
