<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

/** The public receipt check (PLAN T12.2): no sign-in, only what the receipt prints, the renter's name masked. */
final class ReceiptVerificationTest extends DatabaseTestCase
{
    private const PASSWORD = 'correct horse battery';

    private World $world;
    private string $renter;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
        $this->renter = $this->renterRow('منى علي حسن');
        wp_set_password(self::PASSWORD, $this->world->a->user('owner'));
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testAnyoneWithTheLinkSeesTheReceiptAndWhetherItStillStands(): void
    {
        $owner = $this->world->a->user('owner');
        [$status] = $this->call($owner, 'PUT', '/settings', [
            'timezone' => 'Africa/Cairo', 'currency' => 'EGP', 'locale' => 'ar', 'receipt_prefix' => 'RCPT-',
            'display_name' => 'عقارات النيل', 'rounding_mode' => 'half_up', 'rounding_unit' => 100,
            'default_grace_days' => 0,
        ]);
        self::assertSame(200, $status);
        [, $body] = $this->call($owner, 'POST', '/payments', $this->payment(1250000), [], 'verify-pay-1');
        $payment = $body['data']['id'];
        $receipt = $body['data']['receipt'];
        $token = $this->token($receipt['id']);

        [$status, $body, $headers] = $this->verify($token);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([
            'number' => $receipt['number'],
            'status' => 'issued',
            'issuer' => 'عقارات النيل',
            'locale' => 'ar',
            'renter' => 'منى ع. ح.',
            'issued_on' => $body['data']['issued_on'],
            'received_on' => '2026-12-01',
            'amount' => ['amount' => 1250000, 'currency' => 'EGP'],
            'voided_at' => null,
            'replaced_by' => null,
        ], $body['data']);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) $body['data']['issued_on']);
        self::assertSame('private, no-store', $headers['Cache-Control'] ?? null);
        self::assertSame('noindex, nofollow', $headers['X-Robots-Tag'] ?? null);
        self::assertSame('no-referrer', $headers['Referrer-Policy'] ?? null);
        self::assertStringNotContainsString($receipt['id'], (string) wp_json_encode($body), 'No ids leave.');
        self::assertStringNotContainsString($this->renter, (string) wp_json_encode($body));

        // Reversed and recorded again: the printed link now says voided and names the new receipt.
        [$status] = $this->call($owner, 'POST', '/payments/' . $payment . '/reverse', [
            'reason' => 'رقم مرجع خطأ', 'password' => self::PASSWORD,
        ], [], 'verify-reverse-1');
        self::assertSame(200, $status);
        [$status, $again] = $this->call($owner, 'POST', '/payments', $this->payment(1250000) + [
            'replaces_receipt_id' => $receipt['id'],
        ], [], 'verify-pay-2');
        self::assertSame(201, $status, (string) wp_json_encode($again));
        [$status, $body] = $this->verify($token);
        self::assertSame(200, $status);
        self::assertSame('voided', $body['data']['status']);
        self::assertNotNull($body['data']['voided_at']);
        self::assertSame($again['data']['receipt']['number'], $body['data']['replaced_by']);

        // A suspended account's receipts can still be checked.
        $this->db->update($this->db->prefix . 'rm_accounts', ['admin_status' => 'suspended'], [
            'id' => $this->world->a->id,
        ]);
        [$status] = $this->verify($token);
        self::assertSame(200, $status);
    }

    public function testUnknownAndMalformedTokensGetTheSameAnswer(): void
    {
        [$unknownStatus, $unknown] = $this->verify(str_repeat('A', 22));
        foreach ([str_repeat('A', 21), str_repeat('A', 23), "' OR 1=1 -- aaaaaaaaaa", ''] as $bad) {
            [$status, $body] = $this->verify($bad);
            self::assertSame(404, $status, $bad);
            self::assertSame($unknown['error']['code'], $body['error']['code']);
            self::assertSame($unknown['error']['message'], $body['error']['message']);
        }
        self::assertSame(404, $unknownStatus);
        self::assertSame('not_found', $unknown['error']['code']);
    }

    public function testLookupsAreLimitedPerAddress(): void
    {
        for ($i = 0; $i < 30; $i++) {
            [$status] = $this->verify(str_repeat('B', 22));
            self::assertSame(404, $status);
        }
        [$status, $body, $headers] = $this->verify(str_repeat('B', 22));
        self::assertSame(429, $status);
        self::assertSame('rate_limited', $body['error']['code']);
        self::assertGreaterThan(0, (int) ($headers['Retry-After'] ?? 0));
    }

    private function token(string $receipt): string
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'GET', '/receipts/' . $receipt);
        self::assertSame(200, $status);
        return substr((string) $body['data']['verify_url'], -22);
    }

    /** @return array{0: int, 1: array<string, mixed>, 2: array<string, string>} */
    private function verify(string $token): array
    {
        wp_set_current_user(0);
        $request = new WP_REST_Request('GET', '/' . Route::NAMESPACE . '/public/receipts/verify');
        $request->set_query_params(['token' => $token]);
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data, $response->get_headers()];
    }

    /** @return array<string, mixed> */
    private function payment(int $amount): array
    {
        return [
            'renter_id' => $this->renter, 'amount' => ['amount' => $amount, 'currency' => 'EGP'],
            'received_on' => '2026-12-01', 'method' => 'instapay',
        ];
    }

    private function renterRow(string $name): string
    {
        $publicId = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $publicId, 'party_type' => 'individual',
            'full_name' => $name, 'mobile' => '+2010' . random_int(10000000, 99999999),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        int $user,
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        ?string $key = null
    ): array {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_query_params($query);
        if ($key !== null) {
            $request->set_header('Idempotency-Key', $key);
        }
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode((object) $body));
        }
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
