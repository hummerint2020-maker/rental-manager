<?php

declare(strict_types=1);

namespace RentalManager\Kernel;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Container\ModuleLoader;

/** Composition root; the container is never exposed to application/domain code. */
final class Kernel
{
    private static ?self $instance = null;
    /** @var array<string, ModuleDefinition> */
    private array $modules = [];
    private ?Http\Router $router = null;

    private function __construct(private readonly Container $container)
    {
    }

    public static function boot(): self
    {
        if (self::$instance !== null) {
            return self::$instance;
        }
        $kernel = new self(new Container());
        Health\PhpErrorCapture::register();
        Audit\AuditServices::register($kernel->container);
        Http\HttpServices::register($kernel->container);
        Storage\StorageServices::register($kernel->container);
        $kernel->modules = (new ModuleLoader())->load($kernel->container, dirname(__DIR__) . '/Modules');
        $kernel->container->set(Outbox\ListenerRegistry::class, new Outbox\ListenerRegistry($kernel->modules));
        $kernel->container->set(Jobs\DailyJobRegistry::class, new Jobs\DailyJobRegistry($kernel->modules));
        $kernel->container->set(
            Backup\RestoreProbeRegistry::class,
            new Backup\RestoreProbeRegistry($kernel->modules)
        );
        $kernel->container->factory(Db\AccountPurge::class, static function (Container $c): Db\AccountPurge {
            /** @var Db\Connection $connection */
            $connection = $c->get(Db\Connection::class);
            /** @var Db\TablePrefix $prefix */
            $prefix = $c->get(Db\TablePrefix::class);
            /** @var Storage\StorageInterface $storage */
            $storage = $c->get(Storage\StorageInterface::class);
            /** @var Clock\Clock $clock */
            $clock = $c->get(Clock\Clock::class);
            return new Db\AccountPurge($connection, $prefix, $storage, $clock);
        });
        $schema = new Migrations\SchemaGate(dirname(__DIR__, 2) . '/rental-manager.php');
        $kernel->router = new Http\Router($kernel->container, $schema);
        foreach ($kernel->modules as $module) {
            foreach ($module->routes as $route) {
                if (!$route instanceof Http\Route) {
                    throw new \RentalManager\Kernel\Container\ContainerException(
                        'Module ' . $module->name . ' declares a route that is not a Route.'
                    );
                }
                $kernel->router->add($route);
            }
        }
        $kernel->router->register();
        foreach ($kernel->modules as $module) {
            if ($module->hooks !== null) {
                ($module->hooks)($kernel->container);
            }
        }
        (new Jobs\OutboxDispatcher($kernel->container, $schema))->register();
        (new Jobs\DailyScheduler($kernel->container, $schema))->register();
        Health\AdminPage::register();
        Db\PurgeCommand::register($kernel->container);
        Backup\VerifyCommand::register(new Backup\RestoreVerifier($kernel->container, $schema));
        (new Migrations\Lifecycle(dirname(__DIR__, 2) . '/rental-manager.php'))->register();
        self::$instance = $kernel;
        return $kernel;
    }

    /** @return array<string, ModuleDefinition> */
    public function modules(): array
    {
        return $this->modules;
    }

    /**
     * Read-only view for route coverage tests; registration happens in boot().
     *
     * @return array<string, Http\Route>
     */
    public function routes(): array
    {
        return $this->router?->routes() ?? [];
    }

    public static function activate(): void
    {
        (new Migrations\Lifecycle(dirname(__DIR__, 2) . '/rental-manager.php'))->activate();
    }
}
