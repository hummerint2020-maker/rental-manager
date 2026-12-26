<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use DateTimeImmutable;
use RentalManager\Kernel\Audit\AuditRequest;
use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ModuleLoader;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\SavepointTransaction;
use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Platform\Infrastructure\Admin\AccountAdminScreens;
use RentalManager\Modules\Platform\Infrastructure\Admin\AccountsAdminPage;
use RentalManager\Modules\Platform\Infrastructure\Admin\AuditLabels;
use RentalManager\Modules\Platform\Infrastructure\ProvisionedAccount;
use RentalManager\Tests\Support\DatabaseTestCase;
use RuntimeException;
use WP_UnitTest_Factory;

/** PLAN T9.3: the System Admin's account list, account detail and audited actions. */
final class AccountAdminTest extends DatabaseTestCase
{
    private Container $root;
    private Connection $connection;
    private AccountAdminScreens $screens;
    private ProvisionedAccount $nile;
    private ProvisionedAccount $delta;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = new Connection($this->db, new SavepointTransaction());
        $this->root = new Container();
        AuditServices::register($this->root);
        (new ModuleLoader())->load($this->root, dirname(__DIR__, 2) . '/src/Modules');
        $this->root->set(Connection::class, $this->connection);
        $this->root->set(AuditRequest::class, new AuditRequest('admin-request', '192.0.2.10'));
        $this->root->set(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-17T10:00:00Z')));
        $admin = (new WP_UnitTest_Factory())->user->create(['role' => 'administrator']);
        self::assertIsInt($admin);
        $this->admin = $admin;
        wp_set_current_user($this->admin);
        add_filter('wp_die_handler', static fn (): \Closure => static function (string $message): void {
            throw new RuntimeException('wp_die: ' . $message);
        });
        $page = new AccountsAdminPage($this->root);
        $this->nile = $page->create('Nile Towers', 'nile-owner@example.test', '');
        $this->delta = $page->create('Delta Homes', 'delta-owner@example.test', '');
        $this->screens = new AccountAdminScreens($this->root);
    }

    public function testTheListSearchesAndFiltersAccounts(): void
    {
        $found = $this->screens->accounts(['q' => 'nile'], 1);
        self::assertSame(1, $found['total']);
        self::assertSame(
            [$this->nile->publicId, 'starter', 'trial', 'full'],
            [$found['rows'][0]['public_id'], $found['rows'][0]['plan_code'], $found['rows'][0]['status'],
                $found['rows'][0]['mode']]
        );
        self::assertSame(1, $this->screens->accounts(['q' => strtolower($this->delta->publicId)], 1)['total']);
        self::assertSame(0, $this->screens->accounts(['q' => '%'], 1)['total']);

        $this->screens->apply($this->nile->publicId, 'suspend', ['reason' => 'Fraud check']);
        $suspended = $this->screens->accounts(['admin_status' => 'suspended'], 1);
        self::assertSame([$this->nile->publicId], array_column($suspended['rows'], 'public_id'));
        self::assertSame('blocked', $suspended['rows'][0]['mode']);
        $trials = $this->screens->accounts(['plan' => 'starter', 'status' => 'trial'], 1);
        self::assertSame(
            [$this->delta->publicId, $this->nile->publicId],
            array_column($trials['rows'], 'public_id')
        );
    }

    public function testExtendingActivatesTheSubscriptionAndAuditsTheReason(): void
    {
        $this->assertInvalid(['reason'], 'extend', ['until' => '2027-01-31', 'reason' => '  ']);
        $this->assertInvalid(['until'], 'extend', ['until' => '2026-12-16', 'reason' => 'Paid by transfer']);
        $this->assertInvalid(['until'], 'extend', ['until' => '2027-02-30', 'reason' => 'Paid by transfer']);

        $paid = ['until' => '2027-01-31', 'reason' => 'Paid by transfer'];
        $this->screens->apply($this->nile->publicId, 'extend', $paid);

        self::assertSame(
            ['status' => 'active', 'trial_ends_at' => null, 'current_period_end' => '2027-01-31 23:59:59'],
            $this->connection->fetchRow(
                'SELECT status, trial_ends_at, current_period_end FROM %i WHERE account_id = %d',
                $this->db->prefix . 'rm_subscriptions',
                $this->nile->id
            )
        );
        $audit = $this->lastAudit($this->nile->id);
        self::assertSame(
            ['subscription.extended', 'system_admin', (string) $this->admin, 'Paid by transfer'],
            [$audit['action'], $audit['actor_type'], $audit['actor_user_id'], $audit['reason']]
        );
        self::assertSame('Paid by transfer', $this->screens->detail($this->nile->publicId)['audit'][0]['reason']);
    }

    public function testChangingThePlanMovesToItsLatestVersion(): void
    {
        $this->assertInvalid(['plan'], 'change_plan', ['plan' => 'gold', 'reason' => 'Upgrade']);

        $this->screens->apply($this->nile->publicId, 'change_plan', ['plan' => 'pro', 'reason' => 'Upgrade']);

        $detail = $this->screens->detail($this->nile->publicId);
        self::assertSame(['pro', 1], [$detail['account']['plan_code'], $detail['account']['plan_version']]);
        self::assertSame(500, $detail['limits']['units.max']['value']);
        self::assertSame('subscription.plan_changed', $this->lastAudit($this->nile->id)['action']);
        self::assertSame('starter', $this->screens->detail($this->delta->publicId)['account']['plan_code']);
    }

    public function testSuspendingBlocksTheAccountUntilItIsReactivated(): void
    {
        $standing = $this->root->get(AccountStanding::class);
        self::assertInstanceOf(AccountStanding::class, $standing);

        $this->screens->apply($this->nile->publicId, 'suspend', ['reason' => 'Chargeback']);
        self::assertSame('blocked', $standing->of($this->nile->id)['mode']);
        self::assertSame('full', $standing->of($this->delta->id)['mode']);
        self::assertSame('account.suspended', $this->lastAudit($this->nile->id)['action']);

        $this->screens->apply($this->nile->publicId, 'reactivate', ['reason' => 'Resolved']);
        self::assertSame('full', $standing->of($this->nile->id)['mode']);
        self::assertSame('account.reactivated', $this->lastAudit($this->nile->id)['action']);
    }

    public function testAnOverrideReplacesTheLimitUntilItIsRevoked(): void
    {
        $this->assertInvalid(['key'], 'grant_override', ['key' => 'units.min', 'value' => '3', 'reason' => 'x']);
        $this->assertInvalid(['value'], 'grant_override', ['key' => 'receipts.qr', 'value' => '2', 'reason' => 'x']);
        $this->assertInvalid(
            ['expires_at'],
            'grant_override',
            ['key' => 'units.max', 'value' => '3', 'expires_at' => '2026-12-01', 'reason' => 'x']
        );

        $this->screens->apply(
            $this->nile->publicId,
            'grant_override',
            ['key' => 'units.max', 'value' => '25', 'expires_at' => '2027-03-01', 'reason' => 'Pilot']
        );
        $detail = $this->screens->detail($this->nile->publicId);
        self::assertSame(['value' => 25, 'used' => 0], $detail['limits']['units.max']);
        self::assertSame(10, $this->screens->detail($this->delta->publicId)['limits']['units.max']['value']);
        $override = $detail['overrides'][0];
        self::assertSame(['units.max', 25, 'Pilot', '2027-03-01 23:59:59', null], [
            $override['key'], $override['value'], $override['reason'], $override['expires_at'],
            $override['revoked_at'],
        ]);
        self::assertSame('override.granted', $this->lastAudit($this->nile->id)['action']);

        // Another account's override is not found here.
        $this->expectNotFound($this->delta->publicId, $override['id']);

        $this->screens->apply(
            $this->nile->publicId,
            'revoke_override',
            ['override' => (string) $override['id'], 'reason' => 'Pilot over']
        );
        self::assertSame(10, $this->screens->detail($this->nile->publicId)['limits']['units.max']['value']);
        self::assertSame('override.revoked', $this->lastAudit($this->nile->id)['action']);
        $this->expectNotFound($this->nile->publicId, $override['id']);
    }

    public function testTheAdminRequestsSupportAccessFromTheOwner(): void
    {
        $this->assertInvalid(['hours'], 'request_support', ['scope' => 'read_only', 'hours' => '80', 'reason' => 'x']);

        $this->screens->apply(
            $this->nile->publicId,
            'request_support',
            ['scope' => 'read_write', 'hours' => '12', 'reason' => 'Ticket 77']
        );

        $support = $this->screens->detail($this->nile->publicId)['support'];
        self::assertSame(
            ['read_write', 12, 'Ticket 77', 'pending', null],
            [$support[0]['scope'], $support[0]['hours'], $support[0]['reason'], $support[0]['state'],
                $support[0]['expires_at']]
        );
        self::assertSame('support.requested', $this->lastAudit($this->nile->id)['action']);
        self::assertSame([], $this->screens->detail($this->delta->publicId)['support']);
    }

    public function testTheAccountsPageOpensOnTheListAndKeepsTheFormsFolded(): void
    {
        $_GET = [];
        ob_start();
        (new AccountsAdminPage($this->root))->render();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('Nile Towers', $html);
        self::assertStringContainsString('Any plan', $html);
        self::assertStringNotContainsString('<details class="rm-box" open>', $html);
        self::assertLessThan(strpos($html, 'rm_account_name'), strpos($html, 'Nile Towers'));

        $_GET = ['rm_error' => 'invalid_name'];
        ob_start();
        (new AccountsAdminPage($this->root))->render();
        self::assertStringContainsString('<details class="rm-box" open>', (string) ob_get_clean());
        $_GET = [];
    }

    public function testAnAccountPageSaysWhatHappenedInWords(): void
    {
        $this->screens->apply($this->nile->publicId, 'suspend', ['reason' => 'Fraud check']);
        ob_start();
        $this->screens->renderDetail($this->nile->publicId);
        $html = (string) ob_get_clean();
        self::assertStringContainsString('<td title="account.suspended">Account suspended</td>', $html);
        self::assertStringContainsString('System admin', $html);
        self::assertStringContainsString('Reactivate account', $html);
        self::assertSame('some.new_action', AuditLabels::action('some.new_action'));
    }

    public function testAnUnknownAccountIsNotFound(): void
    {
        $this->expectException(NotFound::class);
        $this->screens->detail('ACC-UNKNOWN');
    }

    public function testOnlySystemAdminsUseTheScreens(): void
    {
        $editor = (new WP_UnitTest_Factory())->user->create(['role' => 'editor']);
        self::assertIsInt($editor);
        wp_set_current_user($editor);
        foreach (
            [
            fn () => $this->screens->accounts([], 1),
            fn () => $this->screens->detail($this->nile->publicId),
            fn () => $this->screens->apply($this->nile->publicId, 'suspend', ['reason' => 'x']),
            ] as $call
        ) {
            try {
                $call();
                self::fail('A non-admin reached the account screens.');
            } catch (RuntimeException $error) {
                self::assertSame('wp_die: You are not allowed to manage accounts.', $error->getMessage());
            }
        }
        self::assertSame('active', $this->connection->fetchValue(
            'SELECT admin_status FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_accounts',
            $this->nile->id
        ));
    }

    /**
     * @param list<string> $fields
     * @param array<string, string> $input
     */
    private function assertInvalid(array $fields, string $operation, array $input): void
    {
        $count = $this->connection->fetchValue(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_audit_log',
            $this->nile->id
        );
        try {
            $this->screens->apply($this->nile->publicId, $operation, $input);
            self::fail('Expected a validation failure.');
        } catch (ValidationFailed $error) {
            /** @var array<string, string> $errors */
            $errors = $error->details()['fields'];
            self::assertSame($fields, array_keys($errors));
        }
        self::assertSame($count, $this->connection->fetchValue(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_audit_log',
            $this->nile->id
        ));
    }

    private function expectNotFound(string $publicId, int $overrideId): void
    {
        try {
            $this->screens->apply($publicId, 'revoke_override', ['override' => (string) $overrideId, 'reason' => 'x']);
            self::fail('Expected not found.');
        } catch (NotFound) {
            self::addToAssertionCount(1);
        }
    }

    /** @return array{action: string, actor_type: string, actor_user_id: string, reason: ?string} */
    private function lastAudit(int $accountId): array
    {
        $row = $this->connection->fetchRow(
            'SELECT action, actor_type, actor_user_id, meta_json FROM %i WHERE account_id = %d '
                . 'ORDER BY id DESC LIMIT 1',
            $this->db->prefix . 'rm_audit_log',
            $accountId
        );
        self::assertNotNull($row);
        $meta = json_decode((string) $row['meta_json'], true);
        return [
            'action' => (string) $row['action'],
            'actor_type' => (string) $row['actor_type'],
            'actor_user_id' => (string) $row['actor_user_id'],
            'reason' => is_array($meta) && isset($meta['reason']) ? (string) $meta['reason'] : null,
        ];
    }
}
