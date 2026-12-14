<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

final class RentersTest extends DatabaseTestCase
{
    private const RAW_ID = '29901011234567';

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

    public function testStaffCreateAndEditRentersWithTheIdNumberSealedAndMasked(): void
    {
        $manager = $this->world->a->user('manager');
        [$status, $body] = $this->call($manager, 'POST', '/renters', [
            'party_type' => 'individual', 'full_name' => ' أحمد علي ', 'mobile' => '010 1234 5678',
            'email' => 'Ahmed@Example.TEST', 'id_number' => '2990-1011-2345 67', 'employer' => 'شركة النيل',
            'emergency_contact' => ['name' => 'منى', 'mobile' => '01198765432', 'relation' => 'أخت'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $renter = $body['data'];
        self::assertSame(
            ['id', 'party_type', 'full_name', 'mobile', 'email', 'employer', 'emergency_contact', 'id_number_last4',
                'portal', 'archived_at', 'created_at', 'updated_at'],
            array_keys($renter)
        );
        self::assertSame(
            ['individual', 'أحمد علي', '+201012345678', 'ahmed@example.test', 'شركة النيل', '4567', 'none'],
            [$renter['party_type'], $renter['full_name'], $renter['mobile'], $renter['email'], $renter['employer'],
                $renter['id_number_last4'], $renter['portal']]
        );
        self::assertSame(
            ['name' => 'منى', 'mobile' => '+201198765432', 'relation' => 'أخت'],
            $renter['emergency_contact']
        );

        $stored = (string) $this->db->get_var($this->db->prepare(
            'SELECT id_number_enc FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_renters',
            $renter['id']
        ));
        self::assertMatchesRegularExpression('/^v1\.[0-9a-f]{8}\./', $stored);
        self::assertStringNotContainsString(self::RAW_ID, $stored);

        foreach ([['GET', '/renters'], ['GET', '/renters/' . $renter['id']]] as [$method, $path]) {
            [$status, $body] = $this->call($this->world->a->user('owner'), $method, $path);
            self::assertSame(200, $status);
            self::assertStringNotContainsString(self::RAW_ID, (string) wp_json_encode($body), $path);
        }

        [$status, $body] = $this->call($manager, 'PATCH', '/renters/' . $renter['id'], [
            'employer' => null, 'id_number' => '30001011234999',
        ]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([null, '4999'], [$body['data']['employer'], $body['data']['id_number_last4']]);
        // The same number again is no change.
        [$status] = $this->call($manager, 'PATCH', '/renters/' . $renter['id'], ['id_number' => '30001011234999']);
        self::assertSame(200, $status);
        [$status, $body] = $this->call($manager, 'PATCH', '/renters/' . $renter['id'], ['id_number' => null]);
        self::assertSame(200, $status);
        self::assertNull($body['data']['id_number_last4']);

        self::assertCount(1, $this->audit('renter.created'));
        self::assertSame(['after' => '4567'], $this->audit('renter.created')[0]['id_number_last4']);
        self::assertSame([
            [
                'employer' => ['before' => 'شركة النيل', 'after' => null],
                'id_number_last4' => ['before' => '4567', 'after' => '4999'],
                'id_number_changed' => ['after' => true],
            ],
            [
                'id_number_last4' => ['before' => '4999', 'after' => null],
                'id_number_changed' => ['after' => true],
            ],
        ], $this->audit('renter.updated'));
        $everything = (string) wp_json_encode($this->db->get_col($this->db->prepare(
            'SELECT diff_json FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id
        )));
        self::assertStringNotContainsString(self::RAW_ID, $everything);
        self::assertStringNotContainsString('30001011234999', $everything);
    }

    public function testRevealReturnsTheNumberAndIsAudited(): void
    {
        $id = $this->create('سارة', self::RAW_ID);
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', '/renters/' . $id . '/reveal-id');
        self::assertSame(200, $status);
        self::assertSame(['id_number' => self::RAW_ID], $body['data']);
        $entries = $this->db->get_results($this->db->prepare(
            'SELECT actor_user_id, diff_json, meta_json FROM %i WHERE account_id = %d AND action = %s',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            'renter.id_revealed'
        ), ARRAY_A);
        self::assertCount(1, $entries);
        self::assertSame($this->world->a->user('owner'), (int) $entries[0]['actor_user_id']);
        self::assertStringNotContainsString(self::RAW_ID, (string) wp_json_encode($entries));

        $noId = $this->create('بلا رقم');
        [$status] = $this->call($this->world->a->user('owner'), 'POST', '/renters/' . $noId . '/reveal-id');
        self::assertSame(404, $status);
    }

    public function testValidationReportsEachField(): void
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', '/renters', [
            'party_type' => 'trust', 'full_name' => '', 'mobile' => '12', 'email' => 'nope', 'id_number' => '12',
            'emergency_contact' => ['mobile' => 'x'], 'portal_user_id' => 5,
        ]);
        self::assertSame(400, $status);
        self::assertSame('validation_failed', $body['error']['code']);
        self::assertSame(
            ['full_name' => 'required', 'party_type' => 'not_allowed', 'portal_user_id' => 'unknown'],
            $body['error']['details']['fields']
        );
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', '/renters', [
            'party_type' => 'company', 'full_name' => 'شركة', 'mobile' => '12', 'email' => 'nope', 'id_number' => '12',
            'emergency_contact' => ['mobile' => 'x'],
        ]);
        self::assertSame(400, $status);
        self::assertSame([
            'email' => 'invalid', 'emergency_contact.mobile' => 'invalid', 'id_number' => 'invalid',
            'mobile' => 'invalid',
        ], self::sorted($body['error']['details']['fields']));
    }

    public function testFiltersSearchArchiveAndAccountIsolation(): void
    {
        $owner = $this->world->a->user('owner');
        $person = $this->create('كريم');
        [, $body] = $this->call($owner, 'POST', '/renters', [
            'party_type' => 'company', 'full_name' => 'شركة الدلتا', 'mobile' => '01555555555',
        ]);
        $company = $body['data']['id'];
        $names = fn (array $query): array
            => array_column($this->call($owner, 'GET', '/renters', null, $query)[1]['data'], 'id');
        self::assertSame([$company], $names(['party_type' => 'company']));
        self::assertSame([$company], $names(['q' => '1555555']));
        self::assertSame([$person], $names(['q' => 'كريم']));
        [, $page] = $this->call($owner, 'GET', '/renters', null, ['per_page' => '1']);
        self::assertSame(['page' => 1, 'per_page' => 1, 'total' => 2], $page['meta']);

        [$status, $body] = $this->call($owner, 'POST', '/renters/' . $person . '/archive');
        self::assertSame(200, $status);
        self::assertNotNull($body['data']['archived_at']);
        self::assertSame([$company], $names([]));
        self::assertSame([$person], $names(['archived' => '1']));
        [$status, $body] = $this->call($owner, 'POST', '/renters/' . $person . '/invite');
        self::assertSame(422, $status);
        self::assertSame('renter_archived', $body['error']['code']);
        [$status] = $this->call($owner, 'POST', '/renters/' . $person . '/restore');
        self::assertSame(200, $status);
        self::assertSame(1, count($this->audit('renter.archived')));
        self::assertSame(1, count($this->audit('renter.restored')));

        [, $body] = $this->call($this->world->b->user('owner'), 'GET', '/renters', null, [], 'b');
        self::assertSame([], $body['data']);
        [$status, $body] = $this->call(null, 'GET', '/renters');
        self::assertSame(401, $status);
    }

    public function testInvitationLinksOneMemberToTheRenterWhoThenSeesOnlyTheirOwnRecord(): void
    {
        $owner = $this->world->a->user('owner');
        $quiet = $this->create('بلا تواصل');
        [$status, $body] = $this->call($owner, 'POST', '/renters/' . $quiet . '/invite');
        self::assertSame(400, $status);
        self::assertSame(['contact' => 'required'], $body['error']['details']['fields']);

        $other = $this->create('مستأجر آخر', self::RAW_ID);
        [, $body] = $this->call($owner, 'POST', '/renters', [
            'party_type' => 'individual', 'full_name' => 'ليلى', 'mobile' => '01277777777',
            'id_number' => '28812120000777',
        ]);
        $leila = $body['data']['id'];
        [$status, $first] = $this->call($this->world->a->user('manager'), 'POST', '/renters/' . $leila . '/invite');
        self::assertSame(201, $status, (string) wp_json_encode($first));
        self::assertSame(['id', 'token', 'expires_at'], array_keys($first['data']));
        [, $body] = $this->call($owner, 'GET', '/renters/' . $leila);
        self::assertSame('invited', $body['data']['portal']);

        // A new link replaces the old one.
        [, $second] = $this->call($owner, 'POST', '/renters/' . $leila . '/invite');
        [$status, $body] = $this->call(null, 'POST', '/invitations/accept', [
            'token' => $first['data']['token'], 'password' => 'renter secret', 'display_name' => 'Leila',
        ]);
        self::assertSame(404, $status);
        [$status, $body] = $this->call(null, 'POST', '/invitations/accept', [
            'token' => $second['data']['token'], 'password' => 'renter secret', 'display_name' => 'Leila',
        ]);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        $user = (int) $this->db->get_var($this->db->prepare(
            'SELECT user_id FROM %i WHERE type = %s AND value = %s',
            $this->db->prefix . 'rm_login_identifiers',
            'mobile',
            '+201277777777'
        ));
        self::assertGreaterThan(0, $user);

        [, $body] = $this->call($owner, 'GET', '/renters/' . $leila);
        self::assertSame('active', $body['data']['portal']);
        [$status, $body] = $this->call($owner, 'POST', '/renters/' . $leila . '/invite');
        self::assertSame(409, $status);
        self::assertSame('renter_already_linked', $body['error']['code']);

        // The renter sees and reveals only their own record, and manages nothing.
        [$status, $body] = $this->call($user, 'GET', '/renters');
        self::assertSame(200, $status);
        self::assertSame([$leila], array_column($body['data'], 'id'));
        self::assertArrayNotHasKey('portal', $body['data'][0]);
        [$status, $body] = $this->call($user, 'POST', '/renters/' . $leila . '/reveal-id');
        self::assertSame(200, $status);
        self::assertSame('28812120000777', $body['data']['id_number']);
        foreach ([['GET', '/renters/' . $other], ['POST', '/renters/' . $other . '/reveal-id']] as [$m, $p]) {
            [$status] = $this->call($user, $m, $p);
            self::assertSame(404, $status, $m . ' ' . $p);
        }
        foreach (
            [['POST', '/renters', ['party_type' => 'individual', 'full_name' => 'x']],
            ['PATCH', '/renters/' . $leila, ['full_name' => 'x']], ['POST', '/renters/' . $leila . '/archive', null],
            ['POST', '/renters/' . $leila . '/invite', null]] as [$m, $p, $b]
        ) {
            [$status] = $this->call($user, $m, $p, $b);
            self::assertSame(403, $status, $m . ' ' . $p);
        }
    }

    private function create(string $name, ?string $idNumber = null): string
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', '/renters', [
            'party_type' => 'individual', 'full_name' => $name, 'id_number' => $idNumber,
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return (string) $body['data']['id'];
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    private static function sorted(array $fields): array
    {
        ksort($fields);
        return $fields;
    }

    /** @return list<mixed> each entry's decoded diff */
    private function audit(string $action): array
    {
        $rows = $this->db->get_col($this->db->prepare(
            'SELECT diff_json FROM %i WHERE account_id = %d AND action = %s ORDER BY id',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            $action
        ));
        return array_map(static fn (string $json): mixed => json_decode($json, true), $rows);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        ?int $user,
        string $method,
        string $path,
        ?array $body = null,
        array $query = [],
        string $account = 'a'
    ): array {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $account === 'a' ? $this->world->a->publicId : $this->world->b->publicId);
        $request->set_query_params($query);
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
