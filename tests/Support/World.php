<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use RuntimeException;
use WP_UnitTest_Factory;
use wpdb;

final class World
{
    private static int $sequence = 0;
    public readonly TestAccount $a;
    public readonly TestAccount $b;
    private WP_UnitTest_Factory $factory;

    public function __construct(private wpdb $db, ?WP_UnitTest_Factory $factory = null)
    {
        $factory ??= new WP_UnitTest_Factory();
        $this->factory = $factory;
        $this->a = $this->account('A', $factory);
        $this->b = $this->account('B', $factory);
    }

    private function account(string $name, WP_UnitTest_Factory $factory): TestAccount
    {
        $publicId = self::publicId();
        $now = gmdate('Y-m-d H:i:s');
        $stamps = ['created_at' => $now, 'updated_at' => $now];
        $account = $this->insert('accounts', [
            'public_id' => $publicId, 'name' => 'Account ' . $name, 'admin_status' => 'active',
        ] + $stamps);
        $this->insert('settings', [
            'account_id' => $account, 'timezone' => 'Africa/Cairo', 'currency' => 'EGP', 'locale' => 'ar',
            'receipt_prefix' => 'RCPT-', 'rounding_mode' => 'half_up', 'rounding_unit' => 100,
            'default_grace_days' => 0,
        ] + $stamps);
        // Pro, active, no end date: the plan the T9.1 migration gives accounts made before plans.
        $this->insert('subscriptions', [
            'account_id' => $account, 'plan_version_id' => $this->planVersion('pro'), 'status' => 'active',
        ] + $stamps);
        $renter = $this->insert('renters', [
            'account_id' => $account, 'public_id' => self::publicId(), 'full_name' => 'Renter ' . $name,
        ]);
        $users = [];
        $memberships = [];
        foreach (['owner', 'manager', 'renter'] as $role) {
            $key = strtolower(self::publicId());
            $user = $factory->user->create([
                'user_login' => $role . '_' . $key, 'user_email' => $role . '_' . $key . '@example.test',
                'role' => 'rm_client',
            ]);
            if (is_wp_error($user) || !is_int($user) || $user < 1) {
                throw new RuntimeException('Cannot create WordPress fixture user.');
            }
            $users[$role] = $user;
            $memberships[$role] = $this->insert('memberships', [
                'account_id' => $account, 'public_id' => self::publicId(), 'user_id' => $user,
                'role' => $role, 'status' => 'active', 'renter_id' => $role === 'renter' ? $renter : null,
            ] + $stamps);
        }
        if (
            $this->db->update(FixtureSchema::table($this->db, 'renters'), [
            'portal_user_id' => $users['renter'],
            ], ['id' => $renter, 'account_id' => $account]) === false
        ) {
            throw new RuntimeException($this->db->last_error);
        }
        return new TestAccount($account, $publicId, $renter, $users, $memberships);
    }

    /**
     * One more active staff member in an account, for roles the default world leaves out (an accountant, T12.3).
     *
     * @return array{user: int, membership: int}
     */
    public function member(TestAccount $account, string $role): array
    {
        $key = strtolower(self::publicId());
        $user = $this->factory->user->create([
            'user_login' => $role . '_' . $key, 'user_email' => $role . '_' . $key . '@example.test',
            'role' => 'rm_client',
        ]);
        if (is_wp_error($user) || !is_int($user) || $user < 1) {
            throw new RuntimeException('Cannot create WordPress fixture user.');
        }
        $now = gmdate('Y-m-d H:i:s');
        $membership = $this->insert('memberships', [
            'account_id' => $account->id, 'public_id' => self::publicId(), 'user_id' => $user,
            'role' => $role, 'status' => 'active', 'renter_id' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return ['user' => $user, 'membership' => $membership];
    }

    /** A platform admin's override for an account (DOMAIN §16); it replaces the plan value. */
    public function override(TestAccount $account, string $key, int $value, ?string $expiresAt = null): int
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->insert('account_overrides', [
            'account_id' => $account->id, 'entitlement_key' => $key, 'value' => $value, 'reason' => 'test',
            'granted_by' => 1, 'expires_at' => $expiresAt, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function planVersion(string $code): int
    {
        $id = $this->db->get_var($this->db->prepare(
            'SELECT v.id FROM %i v JOIN %i p ON p.id = v.plan_id WHERE p.code = %s AND v.version = 1',
            FixtureSchema::table($this->db, 'plan_versions'),
            FixtureSchema::table($this->db, 'plans'),
            $code
        ));
        if ($id === null) {
            throw new RuntimeException('The seeded plans are missing; run the plugin migrations.');
        }
        return (int) $id;
    }

    /** @param array<string, int|string|null> $values */
    private function insert(string $table, array $values): int
    {
        if ($this->db->insert(FixtureSchema::table($this->db, $table), $values) === false) {
            throw new RuntimeException($this->db->last_error);
        }
        return (int) $this->db->insert_id;
    }

    private static function publicId(): string
    {
        // Valid deterministic Crockford characters for fixtures, not the Phase 1 production ULID generator.
        return str_pad(strtoupper(dechex(++self::$sequence)), 26, '0', STR_PAD_LEFT);
    }
}
