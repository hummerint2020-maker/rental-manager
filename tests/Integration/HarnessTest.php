<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\FixtureSchema;
use RentalManager\Tests\Support\World;

final class HarnessTest extends DatabaseTestCase
{
    public function testKernelBootLoadsDefinitionsOnceWithoutExposingItsContainer(): void
    {
        $kernel = Kernel::boot();
        self::assertSame($kernel, Kernel::boot());
        self::assertCount(13, $kernel->modules());
        foreach ($kernel->modules() as $name => $definition) {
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
            self::assertSame(
                in_array($name, ['Platform', 'Identity', 'Documents', 'Activity'], true),
                $definition->hooks !== null
            );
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
        $publicMethods = (new \ReflectionClass($kernel))->getMethods(\ReflectionMethod::IS_PUBLIC);
        $names = array_map(static fn (\ReflectionMethod $method): string => $method->name, $publicMethods);
        self::assertNotContains('container', $names);
    }

    public function testFixtureTablesUseThePortableCollationAndThePinnedProductionDatabase(): void
    {
        $version = (string) $this->db->get_var('SELECT VERSION()');
        $expected = getenv('RM_EXPECT_DB_VERSION');
        if ($expected !== false && $expected !== '') {
            self::assertSame($expected, explode('-', $version)[0]);
        }
        foreach (['accounts', 'settings', 'renters', 'memberships', 'probe'] as $name) {
            $table = FixtureSchema::table($this->db, $name);
            $collation = $this->db->get_var($this->db->prepare(
                'SELECT TABLE_COLLATION FROM information_schema.TABLES '
                    . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
                $table
            ));
            self::assertSame('utf8mb4_unicode_520_ci', $collation, $name);
        }
    }

    public function testWorldHasTwoIndependentAccountsAndAllRoles(): void
    {
        self::assertTrue(class_exists(Kernel::class));
        self::assertTrue(function_exists('as_enqueue_async_action'));
        $world = new World($this->db);
        $accounts = FixtureSchema::table($this->db, 'accounts');
        self::assertSame('2', $this->db->get_var("SELECT COUNT(*) FROM `$accounts`"));
        $memberships = FixtureSchema::table($this->db, 'memberships');
        self::assertSame('6', $this->db->get_var("SELECT COUNT(*) FROM `$memberships`"));
        self::assertNotSame($world->a->id, $world->b->id);
        self::assertNotSame($world->a->publicId, $world->b->publicId);
        foreach ([$world->a, $world->b] as $account) {
            self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/', $account->publicId);
            $settings = FixtureSchema::table($this->db, 'settings');
            $row = $this->db->get_row($this->db->prepare(
                "SELECT timezone, currency, locale, receipt_prefix FROM `$settings` WHERE account_id = %d",
                $account->id
            ), ARRAY_A);
            self::assertSame([
                'timezone' => 'Africa/Cairo', 'currency' => 'EGP', 'locale' => 'ar', 'receipt_prefix' => 'RCPT-',
            ], $row);
            $renters = FixtureSchema::table($this->db, 'renters');
            self::assertSame((string) $account->user('renter'), $this->db->get_var($this->db->prepare(
                "SELECT portal_user_id FROM `$renters` WHERE account_id = %d AND id = %d",
                $account->id,
                $account->renterId
            )));
            foreach (['owner', 'manager', 'renter'] as $role) {
                $user = get_userdata($account->user($role));
                self::assertNotFalse($user);
                self::assertSame(['rm_client'], $user->roles);
                $table = FixtureSchema::table($this->db, 'memberships');
                $row = $this->db->get_row($this->db->prepare(
                    "SELECT * FROM `$table` WHERE account_id = %d AND user_id = %d",
                    $account->id,
                    $user->ID
                ), ARRAY_A);
                self::assertIsArray($row);
                self::assertSame($role, $row['role']);
                self::assertSame('active', $row['status']);
                self::assertSame(
                    $role === 'renter' ? $account->renterId : null,
                    $row['renter_id'] === null ? null : (int) $row['renter_id']
                );
            }
        }
        self::assertCount(6, array_unique(array_merge(array_values($world->a->users), array_values($world->b->users))));
    }

    public function testWordPressAndFixtureRowsActuallyRollBack(): void
    {
        $world = new World($this->db);
        $table = FixtureSchema::table($this->db, 'probe');
        self::assertSame(1, $this->db->insert($table, [
            'account_id' => $world->a->id, 'public_id' => str_repeat('0', 25) . 'Z', 'note' => 'rollback proof',
        ]));
        self::assertSame('1', $this->db->get_var("SELECT COUNT(*) FROM `$table`"));
        FixtureSchema::query($this->db, 'ROLLBACK');
        wp_cache_flush();
        self::assertSame('0', $this->db->get_var("SELECT COUNT(*) FROM `$table`"));
        self::assertFalse(get_userdata($world->a->user('owner')));
        $accounts = FixtureSchema::table($this->db, 'accounts');
        self::assertSame('0', $this->db->get_var("SELECT COUNT(*) FROM `$accounts`"));
        FixtureSchema::query($this->db, 'START TRANSACTION');
    }

    public function testCompositeForeignKeyRejectsAnotherAccountsRenter(): void
    {
        $world = new World($this->db);
        $table = FixtureSchema::table($this->db, 'probe');
        self::assertSame(1, $this->db->insert($table, [
            'account_id' => $world->a->id, 'public_id' => str_repeat('0', 25) . 'Y', 'note' => 'own renter',
            'renter_id' => $world->a->renterId,
        ]));
        $previous = $this->db->suppress_errors();
        try {
            $result = $this->db->insert($table, [
                'account_id' => $world->a->id, 'public_id' => str_repeat('0', 25) . 'X', 'note' => 'foreign renter',
                'renter_id' => $world->b->renterId,
            ]);
            self::assertFalse($result);
            self::assertStringContainsString('foreign key constraint fails', $this->db->last_error);
        } finally {
            $this->db->suppress_errors($previous);
        }
    }
}
