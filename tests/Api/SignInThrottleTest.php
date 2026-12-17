<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

final class SignInThrottleTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[LOGGED_IN_COOKIE]);
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testRepeatedWrongPasswordsLockTheLoginWith429ForTheAppAndWordPressAlike(): void
    {
        $world = new World($this->db);
        $userId = $world->a->user('owner');
        wp_set_password('the right one', $userId);
        $email = get_userdata($userId)->user_email;

        for ($i = 0; $i < 5; $i++) {
            [$status, $body] = $this->login($email, 'wrong ' . $i);
            self::assertSame(401, $status);
            self::assertSame('invalid_credentials', $body['error']['code']);
        }
        [$status, $body, $headers] = $this->login(strtoupper($email), 'the right one');
        self::assertSame(429, $status, (string) wp_json_encode($body));
        self::assertSame('rate_limited', $body['error']['code']);
        self::assertGreaterThan(0, (int) ($headers['Retry-After'] ?? 0));
        self::assertSame(0, get_current_user_id());

        $wordpress = wp_authenticate($email, 'the right one');
        self::assertInstanceOf(\WP_Error::class, $wordpress);
        self::assertSame('rm_login_locked', $wordpress->get_error_code());
    }

    /** @return array{0: int, 1: array<string, mixed>, 2: array<string, string>} */
    private function login(string $identifier, string $password): array
    {
        $request = new WP_REST_Request('POST', '/' . Route::NAMESPACE . '/auth/login');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode(['identifier' => $identifier, 'password' => $password]));
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data, $response->get_headers()];
    }
}
