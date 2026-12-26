<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ContainerException;
use RentalManager\Kernel\Container\ModuleLoader;
use RentalManager\Tests\Support\ArchitectureSandbox;

final class ModuleLoaderTest extends TestCase
{
    public function testLoadsDefinitionsInOrderRegistersLazyServicesAndRetainsAllMetadata(): void
    {
        $sandbox = new ArchitectureSandbox();
        try {
            mkdir($sandbox->directory . '/src/Beta');
            mkdir($sandbox->directory . '/src/Alpha');
            file_put_contents($sandbox->directory . '/src/Alpha/module.php', <<<'PHP'
<?php
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ModuleDefinition;
return new ModuleDefinition('Alpha', static function (Container $container): void {
    $container->factory('service', static fn (Container $c): object => $c->get('dependency'));
}, routes: ['route-fixture'], migrations: ['migration-fixture'],
listeners: ['listener-fixture'], jobs: ['job-fixture']);
PHP);
            file_put_contents($sandbox->directory . '/src/Beta/module.php', <<<'PHP'
<?php
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ModuleDefinition;
return new ModuleDefinition('Beta', static function (Container $container): void {
    $container->set('dependency', new stdClass());
});
PHP);
            $container = new Container();
            $modules = (new ModuleLoader())->load($container, $sandbox->directory . '/src');
            self::assertSame(['Alpha', 'Beta'], array_keys($modules));
            self::assertSame($container->get('dependency'), $container->get('service'));
            self::assertSame(['route-fixture'], $modules['Alpha']->routes);
            self::assertSame(['migration-fixture'], $modules['Alpha']->migrations);
            self::assertSame(['listener-fixture'], $modules['Alpha']->listeners);
            self::assertSame(['job-fixture'], $modules['Alpha']->jobs);
        } finally {
            $sandbox->remove();
        }
    }

    public function testRepositoryModuleMetadataAndPlatformOutboxRegistration(): void
    {
        $modules = (new ModuleLoader())->load(new Container(), dirname(__DIR__, 2) . '/src/Modules');
        self::assertSame([
            'Activity', 'Billing', 'Documents', 'Expenses', 'Identity', 'Leasing', 'Maintenance',
            'Notifications', 'Platform', 'Renters', 'Reporting', 'Settings', 'Units',
        ], array_keys($modules));
        foreach ($modules as $name => $definition) {
            self::assertSame($name, $definition->name);
            $withServices = [
                'Platform', 'Identity', 'Settings', 'Units', 'Renters', 'Leasing', 'Documents', 'Billing', 'Expenses',
                'Maintenance', 'Notifications', 'Activity', 'Reporting',
            ];
            if (in_array($name, $withServices, true)) {
                self::assertNotNull($definition->services);
            } else {
                self::assertNull($definition->services);
            }
            if (in_array($name, ['Platform', 'Identity', 'Documents', 'Activity'], true)) {
                self::assertNotNull($definition->hooks);
            } else {
                self::assertNull($definition->hooks);
            }
            self::assertSame(
                match ($name) {
                    'Platform' => [
                        'GET /me', 'GET /exports', 'POST /exports', 'GET /exports/(?P<id>[^/]+)/download',
                    ],
                    'Identity' => [
                        'GET /members', 'PATCH /members/(?P<id>[^/]+)', 'DELETE /members/(?P<id>[^/]+)',
                        'GET /support-grants',
                        'POST /support-grants/(?P<id>[^/]+)/approve',
                        'POST /support-grants/(?P<id>[^/]+)/reject',
                        'POST /support-grants/(?P<id>[^/]+)/revoke',
                        'GET /invitations', 'POST /invitations', 'DELETE /invitations/(?P<id>[^/]+)',
                        'POST /invitations/accept', 'POST /auth/login', 'POST /auth/code', 'POST /auth/code/verify',
                        'POST /auth/password', 'POST /auth/logout',
                    ],
                    'Settings' => ['GET /settings', 'PUT /settings'],
                    'Activity' => ['GET /activity'],
                    'Units' => [
                        'GET /units', 'POST /units', 'GET /units/(?P<id>[^/]+)', 'PATCH /units/(?P<id>[^/]+)',
                        'POST /units/(?P<id>[^/]+)/archive', 'POST /units/(?P<id>[^/]+)/restore',
                    ],
                    'Renters' => [
                        'GET /renters', 'POST /renters', 'GET /renters/(?P<id>[^/]+)', 'PATCH /renters/(?P<id>[^/]+)',
                        'POST /renters/(?P<id>[^/]+)/archive', 'POST /renters/(?P<id>[^/]+)/restore',
                        'POST /renters/(?P<id>[^/]+)/reveal-id', 'POST /renters/(?P<id>[^/]+)/invite',
                    ],
                    'Documents' => [
                        'POST /documents', 'POST /documents/payment-proofs', 'POST /documents/maintenance-photos',
                        'GET /settings/logo', 'PUT /settings/logo', 'DELETE /settings/logo',
                        'GET /documents',
                        'GET /documents/(?P<id>[^/]+)',
                        'GET /documents/(?P<id>[^/]+)/download',
                    ],
                    'Leasing' => [
                        'GET /contracts', 'POST /contracts', 'POST /contracts/preview', 'GET /contracts/(?P<id>[^/]+)',
                        'PATCH /contracts/(?P<id>[^/]+)', 'GET /contracts/(?P<id>[^/]+)/schedule',
                        'PUT /contracts/(?P<id>[^/]+)/opening-balance', 'POST /contracts/(?P<id>[^/]+)/activate',
                        'POST /contracts/(?P<id>[^/]+)/terminate', 'POST /contracts/(?P<id>[^/]+)/amendments',
                        'POST /contracts/(?P<id>[^/]+)/renew', 'POST /contracts/(?P<id>[^/]+)/close',
                        'POST /contracts/(?P<id>[^/]+)/discard',
                    ],
                    'Billing' => [
                        'GET /charges', 'POST /charges', 'POST /charges/(?P<id>[^/]+)/waive',
                        'POST /payments', 'GET /payments/(?P<id>[^/]+)',
                        'POST /payments/(?P<id>[^/]+)/reverse',
                        'GET /renters/(?P<id>[^/]+)/credit', 'GET /renters/(?P<id>[^/]+)/statement',
                        'GET /renters/(?P<id>[^/]+)/statement/csv', 'GET /renters/(?P<id>[^/]+)/statement/pdf',
                        'POST /renters/(?P<id>[^/]+)/credit/allocations',
                        'POST /renters/(?P<id>[^/]+)/credit/refunds', 'GET /submissions', 'POST /submissions',
                        'GET /submissions/(?P<id>[^/]+)', 'PUT /submissions/(?P<id>[^/]+)',
                        'POST /submissions/(?P<id>[^/]+)/withdraw', 'POST /submissions/(?P<id>[^/]+)/approve',
                        'POST /submissions/(?P<id>[^/]+)/reject', 'POST /submissions/(?P<id>[^/]+)/clarify',
                        'GET /deposits', 'GET /contracts/(?P<id>[^/]+)/deposit',
                        'POST /contracts/(?P<id>[^/]+)/deposit-settlement', 'GET /deposit-settlements/(?P<id>[^/]+)',
                        'PUT /deposit-settlements/(?P<id>[^/]+)', 'POST /deposit-settlements/(?P<id>[^/]+)/finalize',
                        'POST /deposit-settlements/(?P<id>[^/]+)/reverse',
                        'GET /receipts', 'GET /receipts/(?P<id>[^/]+)',
                        'GET /receipts/(?P<id>[^/]+)/pdf', 'GET /public/receipts/verify',
                    ],
                    'Expenses' => [
                        'GET /expenses', 'POST /expenses', 'GET /expenses/(?P<id>[^/]+)', 'PUT /expenses/(?P<id>[^/]+)',
                        'DELETE /expenses/(?P<id>[^/]+)', 'POST /expenses/(?P<id>[^/]+)/archive',
                        'POST /expenses/(?P<id>[^/]+)/restore',
                    ],
                    'Maintenance' => [
                        'GET /maintenance', 'POST /maintenance', 'GET /maintenance-options',
                        'GET /maintenance/(?P<id>[^/]+)', 'POST /maintenance/(?P<id>[^/]+)/updates',
                        'POST /maintenance/(?P<id>[^/]+)/assign', 'POST /maintenance/(?P<id>[^/]+)/start',
                        'POST /maintenance/(?P<id>[^/]+)/resolve', 'POST /maintenance/(?P<id>[^/]+)/close',
                        'POST /maintenance/(?P<id>[^/]+)/cancel',
                    ],
                    'Notifications' => [
                        'GET /notifications', 'GET /notifications/unread-count', 'POST /notifications/read-all',
                        'POST /notifications/(?P<id>[^/]+)/read', 'GET /notifications/preferences',
                        'PUT /notifications/preferences',
                    ],
                    'Reporting' => [
                        'GET /dashboard',
                        'GET /reports/overdue',
                        'GET /reports/overdue/csv',
                        'GET /reports/overdue/pdf',
                        'GET /reports/income',
                        'GET /reports/income/csv',
                        'GET /reports/income/pdf',
                        'GET /reports/receipts',
                        'GET /reports/receipts/csv',
                        'GET /reports/receipts/pdf',
                        'GET /reports/deposits',
                        'GET /reports/deposits/csv',
                        'GET /reports/deposits/pdf',
                        'GET /units/(?P<id>[^/]+)/statement',
                        'GET /units/(?P<id>[^/]+)/statement/csv',
                        'GET /units/(?P<id>[^/]+)/statement/pdf',
                    ],
                    default => [],
                },
                array_map(
                    static fn (\RentalManager\Kernel\Http\Route $route): string => $route->id(),
                    $definition->routes
                )
            );
            self::assertSame([], $definition->migrations);
            self::assertSame(
                match ($name) {
                    'Notifications' => [
                        'submission.created', 'submission.resubmitted', 'submission.approved', 'submission.rejected',
                        'submission.clarification_requested', 'maintenance.created', 'maintenance.updated',
                        'deposit.settled', 'charge.due_soon', 'charge.due_today', 'charge.overdue',
                        'charges.overdue_digest', 'contract.expiring', 'contract.expired',
                    ],
                    'Platform' => ['export.requested'],
                    'Activity' => [
                        'contract.activated', 'contract.amended', 'contract.terminated', 'contract.closed',
                        'contract.renewal_created', 'charge.added', 'payment.recorded', 'payment.reversed',
                        'deposit.settled', 'expense.created', 'maintenance.created', 'maintenance.updated',
                    ],
                    default => [],
                },
                array_column($definition->listeners, 'event')
            );
            self::assertSame(
                match ($name) {
                    'Billing' => ['billing.late_fees', 'billing.charge_reminders'],
                    'Leasing' => ['leasing.contract_reminders'],
                    'Platform' => ['platform.expired_exports'],
                    default => [],
                },
                array_column($definition->jobs, 'key')
            );
        }
    }

    public function testInvalidDefinitionIsRejectedBeforeAnyServiceRegistrationRuns(): void
    {
        $sandbox = new ArchitectureSandbox();
        try {
            mkdir($sandbox->directory . '/src/Alpha');
            mkdir($sandbox->directory . '/src/Beta');
            file_put_contents($sandbox->directory . '/src/Alpha/module.php', <<<'PHP'
<?php
return new \RentalManager\Kernel\Container\ModuleDefinition('Alpha', static function ($c): void {
    $c->set('must-not-run', new stdClass());
});
PHP);
            $file = $sandbox->directory . '/src/Beta/module.php';
            $container = new Container();
            $invalid = [
                '<?php return 42;',
                '<?php return new \\RentalManager\\Kernel\\Container\\ModuleDefinition("Other");',
            ];
            foreach ($invalid as $source) {
                file_put_contents($file, $source);
                try {
                    (new ModuleLoader())->load($container, $sandbox->directory . '/src');
                    self::fail('An invalid definition must fail.');
                } catch (ContainerException $error) {
                    self::assertStringContainsString('Expected ModuleDefinition named Beta', $error->getMessage());
                }
            }
            $this->expectException(ContainerException::class);
            $this->expectExceptionMessage('Unknown service: must-not-run');
            $container->get('must-not-run');
        } finally {
            $sandbox->remove();
        }
    }

    public function testMissingDefinitionAndUnavailableDirectoryFailClearly(): void
    {
        $sandbox = new ArchitectureSandbox();
        try {
            $loader = new ModuleLoader();
            self::assertSame([], $loader->load(new Container(), $sandbox->directory . '/src'));
            mkdir($sandbox->directory . '/src/Missing');
            $missing = [
                $sandbox->directory . '/src' => 'Missing module definition:',
                $sandbox->directory . '/absent' => 'Module directory is unavailable:',
            ];
            foreach ($missing as $directory => $message) {
                try {
                    $loader->load(new Container(), $directory);
                    self::fail('Missing configuration must fail.');
                } catch (ContainerException $error) {
                    self::assertStringContainsString($message, $error->getMessage());
                }
            }
        } finally {
            $sandbox->remove();
        }
    }
}
