<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\AccountPurge;
use RentalManager\Kernel\Db\PurgeRefused;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\PrivateLocalStorage;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Storage\StorageRoot;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_UnitTest_Factory;

/**
 * PLAN T11.5 erasure: purging a closed account removes its rows in every module, its files and the users that only
 * belonged to it, keeps everything of other accounts and every user who still has another account or another role,
 * and leaves one record of the purge behind.
 */
final class AccountPurgeTest extends DatabaseTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $this->world = new World($this->db);
        $this->root()->factory(
            StorageInterface::class,
            static fn (): StorageInterface => new PrivateLocalStorage(StorageRoot::location()->path)
        );
    }

    public function testAnActiveAccountIsNotPurged(): void
    {
        try {
            $this->purge()->purge($this->world->a->publicId, 1, 'Owner asked for erasure');
            self::fail('An active account was purged.');
        } catch (PurgeRefused $refused) {
            self::assertSame('Suspend or close the account before purging it.', $refused->getMessage());
        }
        self::assertSame(1, $this->rows('accounts', 'id', $this->world->a->id));
        self::assertSame(3, $this->rows('memberships', 'account_id', $this->world->a->id));
    }

    public function testAReasonIsRequired(): void
    {
        $this->close();
        $this->expectException(PurgeRefused::class);
        $this->purge()->purge($this->world->a->publicId, 1, '   ');
    }

    public function testAClosedAccountIsRemovedWithItsFilesAndOwnUsers(): void
    {
        $a = $this->world->a;
        $b = $this->world->b;
        $this->close();
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        $key = $storage->storeContents($a->publicId, 'scanned id');
        $kept = $storage->storeContents($b->publicId, 'other account');
        // The manager also works for account B; a site editor was added to A as well.
        $this->insert('memberships', [
            'account_id' => $b->id, 'public_id' => strtoupper(bin2hex(random_bytes(13))),
            'user_id' => $a->user('manager'),
            'role' => 'manager', 'status' => 'active', 'created_at' => gmdate('Y-m-d H:i:s'),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $editor = (new WP_UnitTest_Factory())->user->create(['role' => 'editor']);
        self::assertIsInt($editor);
        $this->insert('memberships', [
            'account_id' => $a->id, 'public_id' => strtoupper(bin2hex(random_bytes(13))), 'user_id' => $editor,
            'role' => 'manager', 'status' => 'active', 'created_at' => gmdate('Y-m-d H:i:s'),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->insert('login_identifiers', [
            'user_id' => $a->user('renter'), 'type' => 'mobile', 'value' => '+201012345678',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $result = $this->purge()->purge($a->publicId, 1, 'Owner asked for erasure');

        self::assertSame(1, $result['files']);
        self::assertSame(2, $result['users']);
        self::assertSame(4, $result['rows']['memberships']);
        self::assertSame(1, $result['rows']['accounts']);
        foreach (['memberships', 'test_renters', 'subscriptions', 'account_settings'] as $table) {
            self::assertSame(0, $this->rows($table, 'account_id', $a->id), $table);
            self::assertGreaterThan(0, $this->rows($table, 'account_id', $b->id), $table);
        }
        self::assertSame(0, $this->rows('accounts', 'id', $a->id));
        self::assertSame(1, $this->rows('accounts', 'id', $b->id));
        self::assertFalse($storage->exists($key));
        self::assertTrue($storage->exists($kept));
        self::assertFalse(get_userdata($a->user('owner')));
        self::assertFalse(get_userdata($a->user('renter')));
        self::assertNotFalse(get_userdata($a->user('manager')));
        self::assertNotFalse(get_userdata($editor));
        self::assertSame(0, $this->rows('login_identifiers', 'user_id', $a->user('renter')));

        $record = $this->db->get_row($this->db->prepare(
            'SELECT * FROM %i WHERE account_public_id = %s',
            $this->table('account_purges'),
            $a->publicId
        ), ARRAY_A);
        self::assertIsArray($record);
        self::assertSame('Owner asked for erasure', $record['reason']);
        self::assertSame('1', $record['purged_by_user_id']);
        $counts = json_decode((string) $record['counts_json'], true);
        self::assertIsArray($counts);
        self::assertSame(2, $counts['users']);
        $storage->delete($kept);

        try {
            $this->purge()->purge($a->publicId, 1, 'Again');
            self::fail('A purged account was found again.');
        } catch (PurgeRefused $refused) {
            self::assertSame('No account has that public id.', $refused->getMessage());
        }
    }

    public function testAnAccountClosedLessThanThirtyDaysAgoIsNotPurged(): void
    {
        $this->close(29);
        try {
            $this->purge()->purge($this->world->a->publicId, 1, 'Owner asked for erasure');
            self::fail('A recently closed account was purged.');
        } catch (PurgeRefused $refused) {
            self::assertStringContainsString('It can be purged 30 days later', $refused->getMessage());
        }
        self::assertSame(1, $this->rows('accounts', 'id', $this->world->a->id));
    }

    public function testASuspendedAccountWaitsThirtyDaysFromItsLastSuspension(): void
    {
        $this->db->update(
            $this->table('accounts'),
            ['admin_status' => 'suspended', 'updated_at' => gmdate('Y-m-d H:i:s', time() - 90 * 86400)],
            ['id' => $this->world->a->id]
        );
        // Suspended 60 days ago, reactivated, and suspended again 10 days ago: the wait counts from the last time.
        $this->suspended(60);
        $this->suspended(10);
        try {
            $this->purge()->purge($this->world->a->publicId, 1, 'Owner asked for erasure');
            self::fail('An account suspended 10 days ago was purged.');
        } catch (PurgeRefused $refused) {
            self::assertStringContainsString(gmdate('Y-m-d', time() + 20 * 86400), $refused->getMessage());
        }

        $this->db->query($this->db->prepare(
            'UPDATE %i SET created_at = %s WHERE account_id = %d AND action = %s',
            $this->table('audit_log'),
            gmdate('Y-m-d H:i:s', time() - 31 * 86400),
            $this->world->a->id,
            'account.suspended'
        ));
        $result = $this->purge()->purge($this->world->a->publicId, 1, 'Owner asked for erasure');
        self::assertSame(1, $result['rows']['accounts']);
    }

    private function close(int $daysAgo = 31): void
    {
        $this->db->update(
            $this->table('accounts'),
            ['admin_status' => 'closed', 'updated_at' => gmdate('Y-m-d H:i:s', time() - $daysAgo * 86400)],
            ['id' => $this->world->a->id]
        );
    }

    private function suspended(int $daysAgo): void
    {
        $at = gmdate('Y-m-d H:i:s', time() - $daysAgo * 86400);
        $this->insert('audit_log', [
            'account_id' => $this->world->a->id, 'actor_type' => 'platform_admin', 'actor_user_id' => 1,
            'actor_role' => 'system_admin', 'action' => 'account.suspended', 'entity_type' => 'account',
            'entity_id' => $this->world->a->id, 'diff_json' => '{}', 'meta_json' => '{}', 'request_id' => 'test',
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function purge(): AccountPurge
    {
        // Built fresh, as a CLI run would: a cached purge would hold an earlier test's storage root.
        $root = $this->root();
        $connection = $root->get(Connection::class);
        $prefix = $root->get(TablePrefix::class);
        $storage = $root->get(StorageInterface::class);
        $clock = $root->get(Clock::class);
        self::assertInstanceOf(Connection::class, $connection);
        self::assertInstanceOf(TablePrefix::class, $prefix);
        self::assertInstanceOf(StorageInterface::class, $storage);
        self::assertInstanceOf(Clock::class, $clock);
        return new AccountPurge($connection, $prefix, $storage, $clock);
    }

    /** @param array<string, int|string|null> $row */
    private function insert(string $table, array $row): void
    {
        self::assertNotFalse($this->db->insert($this->table($table), $row), $this->db->last_error);
    }

    private function rows(string $table, string $column, int $value): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE %i = %d',
            $this->table($table),
            $column,
            $value
        ));
    }

    private function root(): Container
    {
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $container);
        return $container;
    }

    private function table(string $name): string
    {
        return $this->db->prefix . 'rm_' . $name;
    }
}
