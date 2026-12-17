<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Http\RateLimit;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Http\RouteAuthorizer;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Backup\AccountIds;
use RentalManager\Kernel\Jobs\ActiveAccounts;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Kernel\Tenancy\AccountPublicIds;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Application\AccountActivation;
use RentalManager\Modules\Platform\Application\AccountAdminStore;
use RentalManager\Modules\Platform\Application\AccountDetail;
use RentalManager\Modules\Platform\Application\ManageAccount;
use RentalManager\Modules\Platform\Application\AccountDirectory;
use RentalManager\Modules\Platform\Application\BuildDataExport;
use RentalManager\Modules\Platform\Application\DataExports;
use RentalManager\Modules\Platform\Application\ExpiredExports;
use RentalManager\Modules\Platform\Application\ExportArchiver;
use RentalManager\Modules\Platform\Application\ExportStore;
use RentalManager\Modules\Platform\Application\DescribeMe;
use RentalManager\Modules\Platform\Application\InitializeAccount;
use RentalManager\Modules\Platform\Application\SubscriptionStart;
use RentalManager\Modules\Platform\Application\ResolveAccount;
use RentalManager\Modules\Platform\Application\UserProfiles;
use RentalManager\Modules\Platform\Infrastructure\AccountResolver;
use RentalManager\Modules\Platform\Infrastructure\AccountProvisioner;
use RentalManager\Modules\Platform\Infrastructure\App\AppShell;
use RentalManager\Modules\Platform\Infrastructure\Admin\AccountsAdminPage;
use RentalManager\Modules\Platform\Infrastructure\CrossAccount\DueOutboxEvents;
use RentalManager\Modules\Platform\Infrastructure\CrossAccount\WpdbAccountDirectory;
use RentalManager\Modules\Platform\Infrastructure\WpUserProfiles;
use RentalManager\Modules\Platform\Presentation\ExportsController;
use RentalManager\Modules\Platform\Presentation\MeController;
use RentalManager\Modules\Platform\Infrastructure\WpdbAccountActivation;
use RentalManager\Modules\Platform\Infrastructure\WpdbAccountAdminStore;
use RentalManager\Modules\Platform\Infrastructure\WpdbAccountStanding;
use RentalManager\Modules\Platform\Infrastructure\WpdbEntitlements;
use RentalManager\Modules\Platform\Infrastructure\WpdbExports;
use RentalManager\Modules\Platform\Infrastructure\ZipExportArchiver;
use RentalManager\Modules\Platform\Infrastructure\WpdbSubscriptionStart;

return new ModuleDefinition(
    'Platform',
    static function (Container $root): void {
        $root->set(DueEvents::class, DueOutboxEvents::class);
        $root->set(Entitlements::class, WpdbEntitlements::class, Lifetime::Scoped);
        $root->set(AccountStanding::class, WpdbAccountStanding::class);
        $root->set(AccountAdminStore::class, WpdbAccountAdminStore::class);
        $root->set(ManageAccount::class, ManageAccount::class, Lifetime::Scoped);
        $root->set(AccountDetail::class, AccountDetail::class, Lifetime::Scoped);
        $root->factory(AccountProvisioner::class, static function (Container $c): AccountProvisioner {
            /** @var Connection $connection */
            $connection = $c->get(Connection::class);
            /** @var TablePrefix $prefix */
            $prefix = $c->get(TablePrefix::class);
            /** @var Clock $clock */
            $clock = $c->get(Clock::class);
            /** @var Ulid $ids */
            $ids = $c->get(Ulid::class);
            return new AccountProvisioner($c, $connection, $prefix->table('accounts'), $clock, $ids);
        });
        $root->factory(AccountActivation::class, static function (Container $scope): AccountActivation {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var TablePrefix $prefix */
            $prefix = $scope->get(TablePrefix::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            return new WpdbAccountActivation($connection, $context, $prefix->table('accounts'), $clock);
        }, Lifetime::Scoped);
        $root->set(SubscriptionStart::class, WpdbSubscriptionStart::class, Lifetime::Scoped);
        $root->set(InitializeAccount::class, InitializeAccount::class, Lifetime::Scoped);
        $root->factory(AccountDirectory::class, static function (Container $c): AccountDirectory {
            /** @var Connection $connection */
            $connection = $c->get(Connection::class);
            /** @var TablePrefix $prefix */
            $prefix = $c->get(TablePrefix::class);
            return new WpdbAccountDirectory($connection, $prefix->table('accounts'));
        });
        $root->factory(ActiveAccounts::class, static function (Container $c): ActiveAccounts {
            /** @var AccountDirectory $directory */
            $directory = $c->get(AccountDirectory::class);
            if (!$directory instanceof ActiveAccounts) {
                throw new \LogicException('The account directory must also list active accounts.');
            }
            return $directory;
        });
        $root->factory(AccountIds::class, static function (Container $c): AccountIds {
            /** @var AccountDirectory $directory */
            $directory = $c->get(AccountDirectory::class);
            if (!$directory instanceof AccountIds) {
                throw new \LogicException('The account directory must also list every account.');
            }
            return $directory;
        });
        $root->factory(AccountPublicIds::class, static function (Container $c): AccountPublicIds {
            /** @var AccountDirectory $directory */
            $directory = $c->get(AccountDirectory::class);
            if (!$directory instanceof AccountPublicIds) {
                throw new \LogicException('The account directory must also look up public ids.');
            }
            return $directory;
        });
        $root->set(UserProfiles::class, new WpUserProfiles());
        // Autowired so this file names no other module's Api (Wiring may only see its own module).
        $root->set(ResolveAccount::class, ResolveAccount::class);
        $root->set(RouteAuthorizer::class, AccountResolver::class);
        $root->set(DescribeMe::class, DescribeMe::class);
        $root->set(MeController::class, MeController::class);
        $root->factory(ExportStore::class, static function (Container $scope): ExportStore {
            /** @var Connection $connection */
            $connection = $scope->get(Connection::class);
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var TablePrefix $prefix */
            $prefix = $scope->get(TablePrefix::class);
            /** @var Ulid $ids */
            $ids = $scope->get(Ulid::class);
            return new WpdbExports($connection, $context, $prefix->table('exports'), $ids);
        }, Lifetime::Scoped);
        $root->set(ExportArchiver::class, ZipExportArchiver::class, Lifetime::Scoped);
        foreach ([DataExports::class, BuildDataExport::class, ExpiredExports::class, ExportsController::class] as $s) {
            $root->set($s, $s, Lifetime::Scoped);
        }
        $root->factory(AppShell::class, static function (): AppShell {
            $plugin = dirname(__DIR__, 3) . '/rental-manager.php';
            return new AppShell(new SchemaGate($plugin), $plugin);
        });
    },
    routes: [
        new Route('GET', '/me', MeController::class, 'show', public: true),
        new Route('GET', '/exports', ExportsController::class, 'index', 'account.export'),
        new Route(
            'POST',
            '/exports',
            ExportsController::class,
            'store',
            'account.export',
            rateLimit: new RateLimit(5, 3600)
        ),
        new Route('GET', '/exports/(?P<id>[^/]+)/download', ExportsController::class, 'download', 'account.export'),
    ],
    listeners: [['event' => DataExports::EVENT, 'service' => BuildDataExport::class]],
    jobs: [['key' => 'platform.expired_exports', 'service' => ExpiredExports::class]],
    hooks: static function (Container $root): void {
        AccountsAdminPage::register($root);
        /** @var AppShell $shell */
        $shell = $root->get(AppShell::class);
        AppShell::register($shell);
    }
);
