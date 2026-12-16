<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Jobs\JobRunner;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Notifications\Application\NotificationListener;
use RuntimeException;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * In-app notifications (PLAN T8.1, DOMAIN §19): outbox events become one notification per member, type, entity and
 * day, never for the member who caused them; each member reads and marks only their own, and keeps email choices.
 */
final class NotificationsTest extends DatabaseTestCase
{
    private World $world;
    private string $renter;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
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
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testEventsNotifyStaffAndTheRenterButNeverTheActorAndOnlyOncePerDay(): void
    {
        $owner = $this->world->a->user('owner');
        $manager = $this->world->a->user('manager');
        $renter = $this->world->a->user('renter');
        $unit = $this->contract('شقة 1');

        [$status, $body] = $this->call($renter, 'POST', '/maintenance', [
            'unit_id' => $unit, 'title' => 'الحنفية بتنقط',
        ], [], 'report');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $request = (string) $body['data']['id'];
        $this->deliver();

        foreach ([$owner, $manager] as $staff) {
            [$status, $body] = $this->call($staff, 'GET', '/notifications');
            self::assertSame(200, $status, (string) wp_json_encode($body));
            self::assertSame(1, $body['meta']['total']);
            $item = $body['data'][0];
            self::assertSame('maintenance_created', $item['type']);
            self::assertSame(['type' => 'maintenance_request', 'id' => $request], $item['entity']);
            self::assertSame(['title' => 'الحنفية بتنقط'], $item['data']);
            self::assertNull($item['read_at']);
        }
        [, $body] = $this->call($renter, 'GET', '/notifications');
        self::assertSame(0, $body['meta']['total'], 'The renter reported it, so the renter is not told.');

        [$status] = $this->call($owner, 'POST', '/maintenance/' . $request . '/assign', [
            'assignee' => 'سباك',
        ], [], 'assign');
        self::assertSame(200, $status);
        [$status] = $this->call($owner, 'POST', '/maintenance/' . $request . '/start', [], [], 'start');
        self::assertSame(200, $status);
        $this->deliver();
        $this->deliver();

        [, $body] = $this->call($owner, 'GET', '/notifications');
        self::assertSame(['maintenance_created'], array_column($body['data'], 'type'));
        [, $body] = $this->call($manager, 'GET', '/notifications');
        self::assertSame(['maintenance_updated', 'maintenance_created'], array_column($body['data'], 'type'));
        self::assertSame('assigned', $body['data'][0]['data']['status'], 'Later updates that day are deduped.');
        [, $body] = $this->call($renter, 'GET', '/notifications');
        self::assertSame(['maintenance_updated'], array_column($body['data'], 'type'));
        $mine = (string) $body['data'][0]['id'];

        [$status, $body] = $this->call($renter, 'GET', '/notifications/unread-count');
        self::assertSame([200, ['count' => 1]], [$status, $body['data']]);
        [$status, $body] = $this->call($manager, 'POST', '/notifications/' . $mine . '/read', []);
        self::assertSame([404, 'not_found'], [$status, $body['error']['code']]);
        [$status, $body] = $this->call($renter, 'POST', '/notifications/' . $mine . '/read', []);
        self::assertSame(200, $status, (string) wp_json_encode($body));
        self::assertNotNull($body['data']['read_at']);
        $readAt = $body['data']['read_at'];
        [, $body] = $this->call($renter, 'POST', '/notifications/' . $mine . '/read', []);
        self::assertSame($readAt, $body['data']['read_at']);
        [, $body] = $this->call($renter, 'GET', '/notifications/unread-count');
        self::assertSame(0, $body['data']['count']);

        [, $body] = $this->call($manager, 'GET', '/notifications', null, ['filter' => 'unread']);
        self::assertSame(2, $body['meta']['total']);
        [$status, $body] = $this->call($manager, 'POST', '/notifications/read-all', []);
        self::assertSame([200, ['marked' => 2]], [$status, $body['data']]);
        [, $body] = $this->call($manager, 'GET', '/notifications', null, ['filter' => 'unread']);
        self::assertSame(0, $body['meta']['total']);
        [, $body] = $this->call($manager, 'GET', '/notifications');
        self::assertSame(2, $body['meta']['total']);
        [$status, $body] = $this->call($manager, 'GET', '/notifications', null, ['filter' => 'all']);
        self::assertSame([400, 'validation_failed'], [$status, $body['error']['code']]);
    }

    public function testEachMemberKeepsTheEmailChoicesOfTheirRole(): void
    {
        $owner = $this->world->a->user('owner');
        $renter = $this->world->a->user('renter');

        [$status, $body] = $this->call($renter, 'GET', '/notifications/preferences');
        self::assertSame([200, ['email' => ['payment_updates' => true]]], [$status, $body['data']]);
        [$status, $body] = $this->call($renter, 'PUT', '/notifications/preferences', [
            'email' => ['payment_updates' => false],
        ]);
        self::assertSame([200, ['email' => ['payment_updates' => false]]], [$status, $body['data']]);
        [, $body] = $this->call($renter, 'GET', '/notifications/preferences');
        self::assertSame(['email' => ['payment_updates' => false]], $body['data']);

        [$status, $body] = $this->call($renter, 'PUT', '/notifications/preferences', [
            'email' => ['overdue_digest' => false, 'payment_updates' => 'no'], 'sms' => true,
        ]);
        self::assertSame(400, $status);
        self::assertSame([
            'email.overdue_digest' => 'unknown', 'email.payment_updates' => 'invalid', 'sms' => 'unknown',
        ], $body['error']['details']['fields']);

        [, $body] = $this->call($owner, 'GET', '/notifications/preferences');
        self::assertSame(['email' => ['overdue_digest' => true]], $body['data']);
        [$status, $body] = $this->call(null, 'GET', '/notifications/preferences');
        self::assertSame(401, $status, (string) wp_json_encode($body));
    }

    public function testPaymentReportResultsAreEmailedOnceThroughWpMailUnlessTheRenterTurnedThemOff(): void
    {
        $renter = $this->world->a->user('renter');
        $renterRef = (int) $this->db->get_var($this->db->prepare(
            'SELECT renter_id FROM %i WHERE id = %d',
            $this->db->prefix . 'rm_memberships',
            $this->world->a->memberships['renter']
        ));
        /** @var list<array<string, mixed>> $mails */
        $mails = [];
        $capture = static function (mixed $short, array $mail) use (&$mails): bool {
            $mails[] = $mail;
            return true;
        };
        add_filter('pre_wp_mail', $capture, 10, 2);
        $scope = $this->root()->scope(new AccountContext($this->world->a->id, null, null, 'system', 'job'));
        $listener = $scope->get(NotificationListener::class);
        self::assertInstanceOf(NotificationListener::class, $listener);

        $event = ['submission_id' => 'SUBMISSION0000000000000001', 'renter_ref' => $renterRef,
            'reason_code' => 'duplicate', 'actor_user_id' => $this->world->a->user('manager')];
        $listener->handle('E1', 'submission.rejected', $event);
        $listener->handle('E1', 'submission.rejected', $event);
        self::assertCount(1, $mails);
        $user = get_userdata($renter);
        self::assertNotFalse($user);
        self::assertSame($user->user_email, $mails[0]['to']);
        self::assertSame('تم رفض إبلاغ الدفع', $mails[0]['subject']);
        self::assertIsString($mails[0]['message']);
        self::assertStringContainsString('dir="rtl"', $mails[0]['message']);
        self::assertStringContainsString('السبب: إبلاغ مكرر', $mails[0]['message']);
        self::assertStringContainsString('/app/payments/SUBMISSION0000000000000001', $mails[0]['message']);
        self::assertNotNull($this->db->get_var($this->db->prepare(
            'SELECT emailed_at FROM %i WHERE user_id = %d AND type = %s',
            $this->db->prefix . 'rm_notifications',
            $renter,
            'submission_rejected'
        )));

        remove_filter('pre_wp_mail', $capture);
        $refuse = static fn (): bool => false;
        add_filter('pre_wp_mail', $refuse);
        try {
            $listener->handle('E2', 'submission.approved', ['submission_id' => 'SUB2', 'renter_ref' => $renterRef]);
            self::fail('A refused email makes the job retry.');
        } catch (RuntimeException) {
        }
        remove_filter('pre_wp_mail', $refuse);
        add_filter('pre_wp_mail', $capture, 10, 2);
        $listener->handle('E2', 'submission.approved', ['submission_id' => 'SUB2', 'renter_ref' => $renterRef]);
        self::assertCount(2, $mails, 'The retry sends the email that failed.');

        [$status] = $this->call($renter, 'PUT', '/notifications/preferences', [
            'email' => ['payment_updates' => false],
        ]);
        self::assertSame(200, $status);
        $listener->handle('E3', 'submission.clarification_requested', [
            'submission_id' => 'SUB3', 'renter_ref' => $renterRef,
        ]);
        self::assertCount(2, $mails);
        [, $body] = $this->call($renter, 'GET', '/notifications');
        self::assertSame(
            ['submission_clarification_requested', 'submission_approved', 'submission_rejected'],
            array_column($body['data'], 'type')
        );
        remove_filter('pre_wp_mail', $capture);
    }

    /** Runs every due outbox event the way the dispatcher does. */
    private function deliver(): void
    {
        $root = $this->root();
        $due = $root->get(DueEvents::class);
        self::assertInstanceOf(DueEvents::class, $due);
        $runner = new JobRunner($root);
        foreach ($due->nextBatch() as $job) {
            $runner->run($job);
        }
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
            $request->set_header('Idempotency-Key', 'notifications-test-' . $key);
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
