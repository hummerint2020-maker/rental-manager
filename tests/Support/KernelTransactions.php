<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\SavepointTransaction;
use RentalManager\Kernel\Kernel;
use ReflectionProperty;
use wpdb;

/**
 * Tests that wrap each case in one outer transaction let the booted Kernel's units of work nest
 * inside it as savepoints, then put the production strategy back.
 */
final class KernelTransactions
{
    public static function useSavepoints(): void
    {
        self::register(true);
    }

    public static function restore(): void
    {
        self::register(false);
    }

    private static function register(bool $savepoints): void
    {
        $instance = (new ReflectionProperty(Kernel::class, 'instance'))->getValue();
        if (!$instance instanceof Kernel) {
            return;
        }
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue($instance);
        if (!$container instanceof Container) {
            return;
        }
        $container->factory(Connection::class, static function () use ($savepoints): Connection {
            /** @var wpdb $db */
            $db = $GLOBALS['wpdb'];
            return new Connection($db, $savepoints ? new SavepointTransaction() : null);
        });
    }
}
