<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

final class SettingsTest extends DatabaseTestCase
{
    private const VALID = [
        'timezone' => 'Asia/Riyadh',
        'currency' => 'sar',
        'locale' => 'en',
        'receipt_prefix' => 'inv/',
        'display_name' => 'Nile Towers',
        'rounding_mode' => 'half_even',
        'rounding_unit' => 50,
        'default_grace_days' => 5,
    ];

    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testOwnerReadsTheirAccountSettings(): void
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'GET', '/settings');
        self::assertSame(200, $status);
        self::assertSame([
            'timezone' => 'Africa/Cairo',
            'currency' => 'EGP',
            'locale' => 'ar',
            'receipt_prefix' => 'RCPT-',
            'display_name' => null,
            'rounding_mode' => 'half_up',
            'rounding_unit' => 100,
            'default_grace_days' => 0,
        ], $body['data']);
    }

    public function testOnlyOwnersManageSettings(): void
    {
        foreach (['manager', 'renter'] as $role) {
            [$status] = $this->call($this->world->a->user($role), 'GET', '/settings');
            self::assertSame(403, $status, $role);
            [$status] = $this->call($this->world->a->user($role), 'PUT', '/settings', self::VALID);
            self::assertSame(403, $status, $role);
        }
        [$status] = $this->call(null, 'GET', '/settings');
        self::assertSame(401, $status);
        self::assertSame('Africa/Cairo', $this->setting('timezone'));
    }

    public function testOwnerUpdatesSettingsWithAuditOfChangedFieldsOnly(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'PUT', '/settings', self::VALID);
        self::assertSame(200, $status);
        self::assertSame('SAR', $body['data']['currency']);
        self::assertSame('INV/', $body['data']['receipt_prefix']);
        self::assertSame('Asia/Riyadh', $this->setting('timezone'));
        self::assertSame('SAR', $this->setting('currency'));
        self::assertSame('en', $this->setting('locale'));
        self::assertSame('50', $this->setting('rounding_unit'));
        self::assertSame('5', $this->setting('default_grace_days'));

        // Account B is untouched.
        self::assertSame('Africa/Cairo', $this->setting('timezone', 'b'));

        // Same values again: no write, no audit entry. Then clear the display name.
        [$status] = $this->call($owner, 'PUT', '/settings', self::VALID);
        self::assertSame(200, $status);
        [$status, $body] = $this->call($owner, 'PUT', '/settings', ['display_name' => null] + self::VALID);
        self::assertSame(200, $status);
        self::assertNull($body['data']['display_name']);
        self::assertNull($this->setting('display_name'));

        $audit = $this->audit();
        self::assertCount(2, $audit);
        self::assertSame(['before' => 'Africa/Cairo', 'after' => 'Asia/Riyadh'], $audit[0]['timezone']);
        self::assertSame(['before' => 'EGP', 'after' => 'SAR'], $audit[0]['currency']);
        self::assertSame(['before' => 0, 'after' => 5], $audit[0]['default_grace_days']);
        self::assertSame(['display_name' => ['before' => 'Nile Towers', 'after' => null]], $audit[1]);
    }

    public function testInvalidValuesAreRejectedTogether(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'PUT', '/settings', [
            'timezone' => 'Mars/Olympus',
            'currency' => 'XYZ',
            'locale' => 'fr',
            'receipt_prefix' => 'rc pt',
            'rounding_mode' => 'up',
            'rounding_unit' => 3,
            'default_grace_days' => 91,
        ] + self::VALID);
        self::assertSame(400, $status);
        self::assertSame('validation_failed', $body['error']['code']);
        self::assertSame([
            'timezone' => 'not_allowed',
            'currency' => 'not_allowed',
            'locale' => 'not_allowed',
            'receipt_prefix' => 'invalid',
            'rounding_mode' => 'not_allowed',
            'rounding_unit' => 'not_allowed',
            'default_grace_days' => 'not_allowed',
        ], $body['error']['details']['fields']);

        [$status, $body] = $this->call($owner, 'PUT', '/settings', ['extra' => 1] + self::VALID);
        self::assertSame(400, $status);
        $missing = self::VALID;
        unset($missing['currency']);
        [$status, $body] = $this->call($owner, 'PUT', '/settings', $missing);
        self::assertSame(400, $status);
        self::assertSame('required', $body['error']['details']['fields']['currency']);

        self::assertSame('Africa/Cairo', $this->setting('timezone'));
        self::assertSame([], $this->audit());
    }

    private function setting(string $column, string $account = 'a'): ?string
    {
        $value = $this->db->get_var($this->db->prepare(
            'SELECT %i FROM %i WHERE account_id = %d',
            $column,
            $this->db->prefix . 'rm_account_settings',
            $account === 'a' ? $this->world->a->id : $this->world->b->id
        ));
        return $value === null ? null : (string) $value;
    }

    /** @return list<mixed> each entry's decoded diff */
    private function audit(): array
    {
        $rows = $this->db->get_col($this->db->prepare(
            'SELECT diff_json FROM %i WHERE account_id = %d AND action = %s ORDER BY id',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            'settings.updated'
        ));
        return array_map(static fn (string $json): mixed => json_decode($json, true), $rows);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(?int $user, string $method, string $path, ?array $body = null): array
    {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body));
        }
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
