<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Files\SampleFiles;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * Maintenance requests (PLAN T7.3, DOMAIN §14): a renter reports on the unit they rent and sees only their own
 * requests; staff assign, start, resolve (a cost becomes a maintenance expense) and close or cancel them.
 */
final class MaintenanceTest extends DatabaseTestCase
{
    private World $world;
    private string $renter;
    /** @var list<string> */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        add_filter('rm_is_uploaded_file', '__return_true');
        $this->world = new World($this->db);
        $this->renter = strtoupper(substr(bin2hex(random_bytes(13)), 0, 26));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'account_id' => $this->world->a->id, 'public_id' => $this->renter, 'party_type' => 'individual',
            'full_name' => 'منى', 'mobile' => '+2010' . random_int(10000000, 99999999),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->update(
            $this->db->prefix . 'rm_memberships',
            ['renter_id' => (int) $this->db->insert_id],
            ['id' => $this->world->a->memberships['renter']]
        );
    }

    protected function tearDown(): void
    {
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        foreach (
            (array) $this->db->get_col($this->db->prepare('SELECT storage_key FROM %i', $this->db->prefix
                . 'rm_documents')) as $key
        ) {
            $storage->delete((string) $key);
        }
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testARenterReportsOnTheirUnitWithPhotosAndSeesOnlyTheirOwnRequests(): void
    {
        $renter = $this->world->a->user('renter');
        $manager = $this->world->a->user('manager');
        $unit = $this->contract('شقة 1');
        $other = $this->unit('شقة 2');

        [$status, $body] = $this->call($renter, 'GET', '/maintenance-options');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame([[$unit, 'شقة 1']], array_map(
            static fn (array $choice): array => [$choice['id'], $choice['name']],
            $body['data']['units']
        ));
        self::assertSame([], $body['data']['responsibilities']);

        $photo = $this->photo($renter);
        [$status, $body] = $this->call($renter, 'POST', '/maintenance', [
            'title' => 'الحنفية بتنقط', 'description' => 'في المطبخ من يومين', 'photo_ids' => [$photo],
        ], [], 'renter-report-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $request = $body['data']['id'];
        self::assertSame(
            ['open', $unit, 'renter', 'في المطبخ من يومين', [$photo]],
            [
                $body['data']['status'], $body['data']['unit']['id'], $body['data']['reporter_type'],
                $body['data']['description'], array_column($body['data']['documents'], 'id'),
            ]
        );
        self::assertArrayNotHasKey('expense', $body['data']);
        self::assertSame([[null, 'open', true]], array_map(
            static fn (array $update): array => [$update['from'], $update['to'], $update['mine']],
            $body['data']['updates']
        ));

        [$status, $body] = $this->call($renter, 'POST', '/maintenance', [
            'unit_id' => $other, 'title' => 'باب',
        ], [], 'renter-report-2');
        self::assertSame([400, ['unit_id' => 'not_found']], [$status, $body['error']['details']['fields']]);
        [$status, $body] = $this->call($renter, 'POST', '/maintenance', [
            'title' => 'صور كتير', 'photo_ids' => ['A', 'B', 'C', 'D', 'E', 'F'],
        ], [], 'renter-report-3');
        self::assertSame([400, ['photo_ids' => 'too_large']], [$status, $body['error']['details']['fields']]);

        [$status, $body] = $this->call($manager, 'POST', '/maintenance', [
            'unit_id' => $other, 'title' => 'دهان السلم',
        ], [], 'staff-report-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $staff = $body['data']['id'];
        self::assertSame('staff', $body['data']['reporter_type']);

        [$status, $body] = $this->call($renter, 'GET', '/maintenance');
        self::assertSame(200, $status);
        self::assertSame([$request], array_column($body['data'], 'id'));
        self::assertSame(1, $body['meta']['total']);
        [$status] = $this->call($renter, 'GET', '/maintenance/' . $staff);
        self::assertSame(404, $status);
        [$status] = $this->call($renter, 'POST', '/maintenance/' . $staff . '/updates', [
            'note' => 'مش بتاعي',
        ], [], 'renter-note-0');
        self::assertSame(404, $status);
        [$status, $body] = $this->call($manager, 'GET', '/maintenance');
        self::assertSame([$staff, $request], array_column($body['data'], 'id'));

        $second = $this->photo($renter);
        [$status, $body] = $this->call($renter, 'POST', '/maintenance/' . $request . '/updates', [
            'note' => 'زادت النهارده', 'photo_ids' => [$second],
        ], [], 'renter-note-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(['زادت النهارده', [$second]], [
            $body['data']['updates'][1]['note'], array_column($body['data']['updates'][1]['documents'], 'id'),
        ]);
        [$status, $body] = $this->call($renter, 'POST', '/maintenance/' . $request . '/updates', [], [], 'empty-1');
        self::assertSame([400, ['note' => 'required']], [$status, $body['error']['details']['fields']]);

        [$status, $body] = $this->call($renter, 'POST', '/maintenance/' . $request . '/assign', [
            'assignee' => 'أنا',
        ], [], 'renter-assign-1');
        self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($renter, 'GET', '/documents/' . $second . '/download');
        self::assertSame(200, $status, 'The renter can open a photo on their own request.');
    }

    public function testStaffMoveARequestThroughItsStepsAndACostBillsTheRenter(): void
    {
        $renter = $this->world->a->user('renter');
        $manager = $this->world->a->user('manager');
        $this->contract('شقة 1');
        [$status, $body] = $this->call($renter, 'POST', '/maintenance', ['title' => 'السخان'], [], 'report-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $request = $body['data']['id'];

        [$status, $body] = $this->call($manager, 'POST', '/maintenance/' . $request . '/start', [], [], 'start-0');
        self::assertSame([422, 'maintenance_wrong_status'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($manager, 'POST', '/maintenance/' . $request . '/assign', [
            'assignee' => 'محمد السباك', 'note' => 'هيعدي بكرة',
        ], [], 'assign-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(['assigned', 'محمد السباك'], [$body['data']['status'], $body['data']['assignee']]);
        [$status, $body] = $this->call($manager, 'POST', '/maintenance/' . $request . '/start', [], [], 'start-1');
        self::assertSame([200, 'in_progress'], [$status, $body['data']['status']]);

        [$status, $body] = $this->call($manager, 'POST', '/maintenance/' . $request . '/resolve', [
            'cost' => ['amount' => 45000, 'currency' => 'EGP'],
        ], [], 'resolve-0');
        self::assertSame([400, ['responsibility' => 'required']], [$status, $body['error']['details']['fields']]);
        [$status, $body] = $this->call($manager, 'POST', '/maintenance/' . $request . '/resolve', [
            'cost' => ['amount' => 45000, 'currency' => 'EGP'], 'responsibility' => 'renter', 'note' => 'اتغير',
        ], [], 'resolve-1');
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertSame(['resolved', 45000, 'renter'], [
            $body['data']['status'], $body['data']['expense']['amount']['amount'],
            $body['data']['expense']['responsibility'],
        ]);
        self::assertNotNull($body['data']['resolved_at']);
        self::assertSame(['maintenance', 'محمد السباك', 'السخان', 1], [
            $this->db->get_var($this->db->prepare(
                'SELECT category FROM %i WHERE public_id = %s',
                $this->db->prefix . 'rm_expenses',
                $body['data']['expense']['id']
            )),
            $this->db->get_var($this->db->prepare(
                'SELECT supplier FROM %i WHERE public_id = %s',
                $this->db->prefix . 'rm_expenses',
                $body['data']['expense']['id']
            )),
            $this->db->get_var($this->db->prepare(
                'SELECT note FROM %i WHERE public_id = %s',
                $this->db->prefix . 'rm_expenses',
                $body['data']['expense']['id']
            )),
            $this->rowsWhere('rm_charges', "type = 'maintenance' AND amount = 45000"),
        ]);

        [$status, $body] = $this->call($renter, 'GET', '/maintenance/' . $request);
        self::assertSame([200, 'resolved'], [$status, $body['data']['status']]);
        self::assertArrayNotHasKey('expense', $body['data'], 'The renter sees their charge in billing, not here.');

        [$status, $body] = $this->call($manager, 'POST', '/maintenance/' . $request . '/close', [], [], 'close-1');
        self::assertSame([200, 'closed'], [$status, $body['data']['status']]);
        self::assertSame(
            [[null, 'open'], ['open', 'assigned'], ['assigned', 'in_progress'], ['in_progress', 'resolved'],
                ['resolved', 'closed']],
            array_map(static fn (array $update): array => [$update['from'], $update['to']], $body['data']['updates'])
        );
        [$status, $body] = $this->call($renter, 'POST', '/maintenance/' . $request . '/updates', [
            'note' => 'لسه',
        ], [], 'note-closed');
        self::assertSame([422, 'maintenance_wrong_status'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($manager, 'GET', '/maintenance', null, ['status' => 'active']);
        self::assertSame([200, 0], [$status, $body['meta']['total']]);
        [$status, $body] = $this->call($manager, 'GET', '/maintenance', null, ['status' => 'closed']);
        self::assertSame([200, [$request]], [$status, array_column($body['data'], 'id')]);
        self::assertSame(
            ['maintenance.created', 'maintenance.assigned', 'maintenance.in_progress', 'maintenance.resolved',
                'maintenance.closed'],
            array_map('strval', $this->db->get_col($this->db->prepare(
                "SELECT action FROM %i WHERE account_id = %d AND action LIKE 'maintenance.%%' ORDER BY id",
                $this->db->prefix . 'rm_audit_log',
                $this->world->a->id
            )))
        );
    }

    public function testCancellingNeedsAReasonAndArchivedUnitsTakeNoNewRequests(): void
    {
        $owner = $this->world->a->user('owner');
        $unit = $this->unit('مخزن');
        [$status, $body] = $this->call($owner, 'POST', '/maintenance', [
            'unit_id' => $unit, 'title' => 'الكهربا',
        ], [], 'report-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $request = $body['data']['id'];

        [$status, $body] = $this->call($owner, 'POST', '/maintenance/' . $request . '/cancel', [], [], 'cancel-0');
        self::assertSame([400, ['note' => 'required']], [$status, $body['error']['details']['fields']]);
        [$status, $body] = $this->call($owner, 'POST', '/maintenance/' . $request . '/cancel', [
            'note' => 'اتصلحت لوحدها',
        ], [], 'cancel-1');
        self::assertSame([200, 'cancelled'], [$status, $body['data']['status']]);
        self::assertNotNull($body['data']['cancelled_at']);
        [$status, $body] = $this->call($owner, 'POST', '/maintenance/' . $request . '/assign', [
            'assignee' => 'حد',
        ], [], 'assign-late');
        self::assertSame([422, 'maintenance_wrong_status'], [$status, $body['error']['code']]);

        [$status, $body] = $this->call($owner, 'POST', '/maintenance', ['title' => 'من غير وحدة'], [], 'report-2');
        self::assertSame([400, ['unit_id' => 'required']], [$status, $body['error']['details']['fields']]);
        [$status] = $this->call($owner, 'POST', '/units/' . $unit . '/archive', []);
        self::assertSame(200, $status);
        [$status, $body] = $this->call($owner, 'POST', '/maintenance', [
            'unit_id' => $unit, 'title' => 'بعد الأرشفة',
        ], [], 'report-3');
        self::assertSame([400, ['unit_id' => 'not_allowed']], [$status, $body['error']['details']['fields']]);
        [$status, $body] = $this->call($owner, 'GET', '/maintenance', null, ['status' => 'unknown']);
        self::assertSame([400, ['status' => 'not_allowed']], [$status, $body['error']['details']['fields'] ?? null]);
    }

    public function testARenterWithoutAnActiveContractCannotReport(): void
    {
        $renter = $this->world->a->user('renter');
        [$status, $body] = $this->call($renter, 'POST', '/maintenance', ['title' => 'أي حاجة'], [], 'report-1');
        self::assertSame([400, ['unit_id' => 'not_allowed']], [$status, $body['error']['details']['fields']]);
        [$status, $body] = $this->call($renter, 'GET', '/maintenance-options');
        self::assertSame([200, []], [$status, $body['data']['units']]);
    }

    private function rowsWhere(string $table, string $where): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND ' . $where,
            $this->db->prefix . $table,
            $this->world->a->id
        ));
    }

    private function photo(int $user): string
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request('POST', '/' . Route::NAMESPACE . '/documents/maintenance-photos');
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $contents = SampleFiles::png();
        $path = (string) wp_tempnam('rm-test-upload');
        file_put_contents($path, $contents);
        $this->temporary[] = $path;
        $request->set_file_params(['file' => [
            'name' => 'photo.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK,
            'size' => strlen($contents),
        ]]);
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        self::assertSame(201, $response->get_status(), (string) wp_json_encode($data));
        self::assertSame('maintenance_photo', $data['data']['type']);
        return (string) $data['data']['id'];
    }

    private function unit(string $name): string
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'POST', '/units', [
            'name' => $name, 'type' => 'apartment',
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return (string) $body['data']['id'];
    }

    /** An active contract running from two months ago for the account's renter on a new unit; returns the unit. */
    private function contract(string $unitName): string
    {
        $owner = $this->world->a->user('owner');
        $unit = $this->unit($unitName);
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $unit, 'renter_id' => $this->renter, 'start_date' => self::day(-60),
            'end_date' => self::day(300), 'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
            'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], [], 'activate-' . $id);
        self::assertSame(200, $status);
        return $unit;
    }

    /** A civil date this many days from today in the account's time zone. */
    private static function day(int $offset): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))
            ->modify(($offset < 0 ? '' : '+') . $offset . ' days')
            ->format('Y-m-d');
    }

    private function root(): Container
    {
        $kernel = Kernel::boot();
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue($kernel);
        self::assertInstanceOf(Container::class, $container);
        return $container;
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
        ?string $key = null
    ): array {
        wp_set_current_user($user ?? 0);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $request->set_query_params($query);
        if ($key !== null) {
            $request->set_header('Idempotency-Key', 'maintenance-test-' . $key);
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
