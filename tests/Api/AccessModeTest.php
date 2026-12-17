<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Modules\Platform\Infrastructure\PlatformSettings;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/** DOMAIN §3 access modes through the real router (PLAN T9.2). */
final class AccessModeTest extends DatabaseTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        $this->world = new World($this->db);
    }

    protected function tearDown(): void
    {
        delete_option(PlatformSettings::OPTION);
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testFullAccountShowsNoBanner(): void
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'GET', '/me');
        self::assertSame(200, $status);
        self::assertSame(['mode' => 'full', 'banner' => null], $body['data']['current']['access']);
    }

    public function testTrialShowsItsEndAndTheAdminMessage(): void
    {
        (new PlatformSettings())->save(7, ['trial' => 'Ask us to upgrade']);
        $ends = gmdate('Y-m-d H:i:s', time() + 3 * 86400);
        $this->subscription($this->world->a->id, 'trial', $ends, null);
        [, $body] = $this->call($this->world->a->user('manager'), 'GET', '/me');
        self::assertSame([
            'mode' => 'full',
            'banner' => ['kind' => 'trial', 'ends_at' => $ends, 'message' => 'Ask us to upgrade'],
        ], $body['data']['current']['access']);
    }

    public function testGraceThenReadOnlyAllowsReadsAndRejectsWrites(): void
    {
        $owner = $this->world->a->user('owner');
        $this->subscription($this->world->a->id, 'active', null, gmdate('Y-m-d H:i:s', time() - 86400));
        [, $body] = $this->call($owner, 'GET', '/me');
        self::assertSame('full', $body['data']['current']['access']['mode']);
        self::assertSame('past_due', $body['data']['current']['access']['banner']['kind']);
        self::assertSame(201, $this->call($owner, 'POST', '/units', ['name' => 'grace', 'type' => 'shop'])[0]);

        $this->subscription($this->world->a->id, 'expired', null, null);
        [, $body] = $this->call($owner, 'GET', '/me');
        self::assertSame('read_only', $body['data']['current']['access']['mode']);
        self::assertSame(200, $this->call($owner, 'GET', '/units')[0]);
        [$status, $body] = $this->call($owner, 'POST', '/units', ['name' => 'late', 'type' => 'shop']);
        self::assertSame(409, $status);
        self::assertSame('account_read_only', $body['error']['code']);
        [$status] = $this->call(
            $this->world->b->user('owner'),
            'POST',
            '/units',
            ['name' => 'other', 'type' => 'shop'],
            $this->world->b->publicId
        );
        self::assertSame(201, $status, 'Account B keeps full access.');
    }

    public function testBlockedKeepsOnlyRenterReceiptReads(): void
    {
        (new PlatformSettings())->save(7, ['blocked' => 'Call 0100 for help']);
        $this->db->update($this->db->prefix . 'rm_accounts', ['admin_status' => 'suspended'], [
            'id' => $this->world->a->id,
        ]);
        foreach (['owner', 'manager'] as $role) {
            [$status, $body] = $this->call($this->world->a->user($role), 'GET', '/units');
            self::assertSame(403, $status, $role);
            self::assertSame('account_blocked', $body['error']['code']);
            self::assertSame(['support_message' => 'Call 0100 for help'], $body['error']['details']);
        }
        $renter = $this->world->a->user('renter');
        self::assertSame(200, $this->call($renter, 'GET', '/receipts')[0]);
        self::assertSame(403, $this->call($renter, 'GET', '/units')[0]);
        [, $body] = $this->call($renter, 'GET', '/me');
        self::assertSame([
            'mode' => 'blocked',
            'banner' => ['kind' => 'blocked', 'ends_at' => null, 'message' => 'Call 0100 for help'],
        ], $body['data']['current']['access']);
    }

    private function subscription(int $account, string $status, ?string $trialEnds, ?string $periodEnd): void
    {
        $this->db->update($this->db->prefix . 'rm_subscriptions', [
            'status' => $status, 'trial_ends_at' => $trialEnds, 'current_period_end' => $periodEnd,
        ], ['account_id' => $account]);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        int $user,
        string $method,
        string $path,
        ?array $body = null,
        ?string $account = null
    ): array {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $account ?? $this->world->a->publicId);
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
