<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;
use WP_REST_Response;

final class ApiHarnessTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testRealRestServerUsesTheFixtureUser(): void
    {
        // A test-only route: core /wp/v2/users is closed to app users since T2.5.
        add_action('rest_api_init', static function (): void {
            register_rest_route('rm-test/v1', '/whoami', [
                'methods' => 'GET',
                'callback' => static fn (): WP_REST_Response => new WP_REST_Response(['id' => get_current_user_id()]),
                'permission_callback' => 'is_user_logged_in',
            ]);
        });
        $GLOBALS['wp_rest_server'] = null;
        $world = new World($this->db);
        wp_set_current_user($world->a->user('owner'));
        $response = rest_do_request(new WP_REST_Request('GET', '/rm-test/v1/whoami'));
        self::assertSame(200, $response->get_status());
        self::assertSame($world->a->user('owner'), $response->get_data()['id']);
        self::assertNotSame($world->b->user('owner'), $response->get_data()['id']);
    }
}
