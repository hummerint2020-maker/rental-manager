<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Clock\SystemClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Jobs\DailyJobRegistry;
use RentalManager\Kernel\Jobs\JobRuns;
use RentalManager\Kernel\Outbox\BufferedEventRecorder;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Outbox\ListenerRegistry;
use RentalManager\Kernel\Outbox\OutboxCleanup;
use RentalManager\Kernel\Outbox\OutboxHistory;
use RentalManager\Kernel\Outbox\WpdbOutboxHistory;
use RentalManager\Kernel\Outbox\OutboxRepository;
use RentalManager\Kernel\Sequences\Sequences;
use RentalManager\Kernel\Sequences\TransactionalSequences;
use RentalManager\Kernel\Tenancy\AccountContext;
use wpdb;

final class AuditServices
{
    public static function register(Container $root): void
    {
        $root->set(Clock::class, SystemClock::class);
        $root->factory(AuditRequest::class, AuditRequest::current(...));
        $root->factory(Connection::class, static function (): Connection {
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new Connection($db);
        });
        $root->factory(TablePrefix::class, static function (): TablePrefix {
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new TablePrefix($db->prefix);
        });
        $root->set(ListenerRegistry::class, new ListenerRegistry([]));
        $root->set(EventRecorder::class, BufferedEventRecorder::class, Lifetime::Scoped);
        $root->set(DailyJobRegistry::class, new DailyJobRegistry([]));
        $root->factory(JobRuns::class, static function (Container $scope): JobRuns {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new JobRuns($connection, $db->prefix . 'rm_job_runs');
        });
        $root->factory(OutboxCleanup::class, static function (Container $scope): OutboxCleanup {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new OutboxCleanup($connection, $context, $clock, $db->prefix . 'rm_outbox');
        }, Lifetime::Scoped);
        $root->factory(OutboxHistory::class, static function (Container $scope): OutboxHistory {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new WpdbOutboxHistory($connection, $context, $db->prefix . 'rm_outbox');
        }, Lifetime::Scoped);
        $root->factory(OutboxRepository::class, static function (Container $scope): OutboxRepository {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new OutboxRepository($connection, $context, $db->prefix . 'rm_outbox', $clock);
        }, Lifetime::Scoped);
        $root->factory(UnitOfWork::class, static function (Container $scope): UnitOfWork {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var AuditRequest $request */
            $request = $scope->get(AuditRequest::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            $batch = new AuditBatch($connection, $context, $db->prefix . 'rm_audit_log', $request, $clock);
            /** @var OutboxRepository $outbox */
            $outbox = $scope->get(OutboxRepository::class);
            /** @var ListenerRegistry $registry */
            $registry = $scope->get(ListenerRegistry::class);
            return new TransactionalUnitOfWork(
                $connection,
                static function (array $events, array $entries) use ($outbox, $registry, $batch): void {
                    $outbox->append($events, $registry);
                    $batch->flush($entries);
                }
            );
        }, Lifetime::Scoped);
        $root->factory(Sequences::class, static function (Container $scope): Sequences {
            /** @var TransactionalUnitOfWork $work */
            $work = $scope->get(UnitOfWork::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new TransactionalSequences($work, $context, $db->prefix . 'rm_sequences');
        }, Lifetime::Scoped);
        $root->set(AuditLog::class, BufferedAuditLog::class, Lifetime::Scoped);
        $root->factory(AuditTrail::class, static function (Container $scope): AuditTrail {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new WpdbAuditTrail($connection, $context, $db->prefix . 'rm_audit_log');
        }, Lifetime::Scoped);
    }
}
