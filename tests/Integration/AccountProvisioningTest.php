<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use DateTimeImmutable;
use InvalidArgumentException;
use RentalManager\Kernel\Audit\AuditRequest;
use RentalManager\Kernel\Audit\AuditServices;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleLoader;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\SavepointTransaction;
use RentalManager\Modules\Identity\Api\MembershipRef;
use RentalManager\Modules\Identity\Api\Memberships;
use RentalManager\Modules\Platform\Infrastructure\Admin\AccountsAdminPage;
use RentalManager\Tests\Support\DatabaseTestCase;
use RuntimeException;
use WP_UnitTest_Factory;
use WP_User;

final class AccountProvisioningTest extends DatabaseTestCase
{
    private Container $root;
    private Connection $connection;
    private AccountsAdminPage $page;
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = new Connection($this->db, new SavepointTransaction());
        $this->root = new Container();
        AuditServices::register($this->root);
        (new ModuleLoader())->load($this->root, dirname(__DIR__, 2) . '/src/Modules');
        $this->root->set(Connection::class, $this->connection);
        $this->root->set(AuditRequest::class, new AuditRequest('provisioning-request', '192.0.2.10'));
        $this->root->set(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-13T21:00:00Z')));
        $this->page = new AccountsAdminPage($this->root);
        $admin = (new WP_UnitTest_Factory())->user->create(['role' => 'administrator']);
        self::assertIsInt($admin);
        $this->admin = $admin;
        wp_set_current_user($this->admin);
        add_filter('wp_die_handler', static fn (): \Closure => static function (string $message): void {
            throw new RuntimeException('wp_die: ' . $message);
        });
    }

    public function testCreatingAnAccountAddsSettingsOwnerMembershipAndAudit(): void
    {
        /** @var list<array<string, mixed>> $mails */
        $mails = [];
        $capture = static function (mixed $short, array $mail) use (&$mails): bool {
            $mails[] = $mail;
            return true;
        };
        add_filter('pre_wp_mail', $capture, 10, 2);
        $account = $this->page->create('  Nile Towers  ', 'new-owner@example.test', 'Mona Adel');
        remove_filter('pre_wp_mail', $capture);

        self::assertCount(1, $mails, 'The new owner gets one welcome email.');
        self::assertSame('new-owner@example.test', $mails[0]['to']);
        self::assertIsString($mails[0]['message']);
        self::assertStringContainsString('dir="rtl"', $mails[0]['message']);
        self::assertStringContainsString('Nile Towers', $mails[0]['message']);
        self::assertSame(1, preg_match('/action=rp&amp;key=([A-Za-z0-9]+)&amp;/', $mails[0]['message'], $match));
        self::assertInstanceOf(WP_User::class, check_password_reset_key($match[1], 'new-owner@example.test'));
        self::assertStringContainsString('/app/login', $mails[0]['message']);

        $row = $this->row('accounts', 'id', $account->id);
        self::assertSame(
            ['Nile Towers', 'active', $account->publicId],
            [$row['name'], $row['admin_status'], $row['public_id']]
        );

        $settings = $this->row('account_settings', 'account_id', $account->id);
        self::assertSame(
            ['Africa/Cairo', 'EGP', 'ar', 'RCPT-', 'Nile Towers', 'half_up', '100', '0'],
            [
                $settings['timezone'], $settings['currency'], $settings['locale'], $settings['receipt_prefix'],
                $settings['display_name'], $settings['rounding_mode'], $settings['rounding_unit'],
                $settings['default_grace_days'],
            ]
        );

        $owner = get_user_by('email', 'new-owner@example.test');
        self::assertNotFalse($owner);
        self::assertSame(['rm_client'], $owner->roles);
        self::assertSame('Mona Adel', $owner->display_name);
        $membership = $this->row('memberships', 'account_id', $account->id);
        self::assertSame(
            [(string) $owner->ID, 'owner', 'active', $account->ownerMembershipPublicId],
            [$membership['user_id'], $membership['role'], $membership['status'], $membership['public_id']]
        );

        $audit = $this->connection->fetchAll(
            'SELECT action, entity_type, entity_id, actor_type, actor_user_id, request_id FROM %i '
                . 'WHERE account_id = %d ORDER BY id',
            $this->db->prefix . 'rm_audit_log',
            $account->id
        );
        self::assertSame([
            ['action' => 'account.created', 'entity_type' => 'account', 'entity_id' => (string) $account->id,
                'actor_type' => 'system_admin', 'actor_user_id' => (string) $this->admin,
                'request_id' => 'provisioning-request'],
            ['action' => 'membership.created', 'entity_type' => 'membership', 'entity_id' => $membership['id'],
                'actor_type' => 'system_admin', 'actor_user_id' => (string) $this->admin,
                'request_id' => 'provisioning-request'],
            ['action' => 'subscription.started', 'entity_type' => 'account', 'entity_id' => (string) $account->id,
                'actor_type' => 'system_admin', 'actor_user_id' => (string) $this->admin,
                'request_id' => 'provisioning-request'],
        ], $audit);

        // A new account starts a 14-day Starter trial (docs/QUESTIONS.md, T9.1).
        $subscription = $this->connection->fetchRow(
            'SELECT p.code, v.version, s.status, s.trial_ends_at, s.current_period_end FROM %i s '
                . 'JOIN %i v ON v.id = s.plan_version_id JOIN %i p ON p.id = v.plan_id WHERE s.account_id = %d',
            $this->db->prefix . 'rm_subscriptions',
            $this->db->prefix . 'rm_plan_versions',
            $this->db->prefix . 'rm_plans',
            $account->id
        );
        self::assertSame([
            'code' => 'starter', 'version' => '1', 'status' => 'trial',
            'trial_ends_at' => '2026-12-27 21:00:00', 'current_period_end' => '2026-12-27 21:00:00',
        ], $subscription);
    }

    public function testAnExistingUserWithTheEmailBecomesTheOwner(): void
    {
        $existing = (new WP_UnitTest_Factory())->user->create(['user_email' => 'existing@example.test']);
        self::assertIsInt($existing);
        $users = count_users()['total_users'];

        $account = $this->page->create('Delta Homes', 'existing@example.test', 'Ignored');

        self::assertSame($users, count_users()['total_users']);
        self::assertSame((string) $existing, $this->row('memberships', 'account_id', $account->id)['user_id']);
    }

    public function testAFailedInitializationLeavesNoAccountBehind(): void
    {
        $this->root->factory(Memberships::class, static fn (): Memberships => new class implements Memberships {
            public function addOwner(int $userId): MembershipRef
            {
                throw new RuntimeException('membership store down');
            }
        }, Lifetime::Scoped);
        $accounts = $this->rowCount('accounts');
        $settings = $this->rowCount('account_settings');

        try {
            $this->page->create('Broken Co', 'broken@example.test', '');
            self::fail('Initialization failure must reach the caller.');
        } catch (RuntimeException $error) {
            self::assertSame('membership store down', $error->getMessage());
        }
        self::assertSame($accounts, $this->rowCount('accounts'));
        self::assertSame($settings, $this->rowCount('account_settings'));
    }

    public function testInvalidInputIsRejectedBeforeAnythingIsWritten(): void
    {
        $accounts = $this->rowCount('accounts');
        foreach ([['', 'a@example.test', 'invalid_name'], ['Name', 'not-an-email', 'invalid_email']] as $case) {
            try {
                $this->page->create($case[0], $case[1], '');
                self::fail('Expected ' . $case[2]);
            } catch (InvalidArgumentException $error) {
                self::assertSame($case[2], $error->getMessage());
            }
        }
        self::assertSame($accounts, $this->rowCount('accounts'));
    }

    public function testOnlySystemAdminsCanCreateAccounts(): void
    {
        $manager = (new WP_UnitTest_Factory())->user->create(['role' => 'editor']);
        self::assertIsInt($manager);
        wp_set_current_user($manager);
        $this->expectExceptionMessage('wp_die: You are not allowed to manage accounts.');
        $this->page->create('Nope', 'nope@example.test', '');
    }

    /** @return array<string, mixed> */
    private function row(string $table, string $column, int $value): array
    {
        $row = $this->connection->fetchRow(
            'SELECT * FROM %i WHERE ' . $column . ' = %d',
            $this->db->prefix . 'rm_' . $table,
            $value
        );
        self::assertNotNull($row, 'Missing ' . $table . ' row.');
        return $row;
    }

    private function rowCount(string $table): string
    {
        return (string) $this->connection->fetchValue(
            'SELECT COUNT(*) FROM %i WHERE %d = 1',
            $this->db->prefix . 'rm_' . $table,
            1
        );
    }
}
