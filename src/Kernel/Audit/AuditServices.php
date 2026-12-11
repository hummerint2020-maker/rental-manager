<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Clock\SystemClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Db\UnitOfWork;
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
            return new TransactionalUnitOfWork($connection, $batch->flush(...));
        }, Lifetime::Scoped);
        $root->set(AuditLog::class, BufferedAuditLog::class, Lifetime::Scoped);
    }
}
