<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\StreamedRestResponse;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\FixtureSchema;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/** Receipts issued with each payment, the register, one receipt (PLAN T5.3) and its PDF (PLAN T5.4). */
final class ReceiptsTest extends DatabaseTestCase
{
    private World $world;
    private string $renter;
    private string $other;
    private string $year;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        $this->world = new World($this->db);
        $this->renter = $this->renterRow('منى');
        $this->db->update(
            $this->db->prefix . 'rm_memberships',
            ['renter_id' => $this->renterId($this->renter)],
            ['id' => $this->world->a->memberships['renter']]
        );
        $this->other = $this->renterRow('سامي');
        $this->year = (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))->format('Y');
        wp_update_user(['ID' => $this->world->a->user('owner'), 'display_name' => 'أحمد المالك']);
    }

    protected function tearDown(): void
    {
        $keys = (array) $this->db->get_col($this->db->prepare('SELECT storage_key FROM %i', $this->documents()));
        foreach ($keys as $key) {
            $this->storage()->delete((string) $key);
        }
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testEachPaymentGetsTheNextNumberAndAnUnchangingSnapshot(): void
    {
        $owner = $this->world->a->user('owner');
        $contract = $this->contract($this->renter, 'شقة 4');
        [$status] = $this->call($owner, 'PUT', '/settings', [
            'timezone' => 'Africa/Cairo', 'currency' => 'EGP', 'locale' => 'ar', 'receipt_prefix' => 'RCPT-',
            'display_name' => 'عقارات النيل', 'rounding_mode' => 'half_up', 'rounding_unit' => 100,
            'default_grace_days' => 0,
        ]);
        self::assertSame(200, $status);

        $payment = $this->payment($this->renter, 1200000);
        [$status, $body] = $this->call($owner, 'POST', '/payments', $payment, [], 'rcpt-key-1');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $first = $body['data']['receipt'];
        self::assertSame(['number' => 'RCPT-' . $this->year . '-000001', 'status' => 'issued'], [
            'number' => $first['number'], 'status' => $first['status'],
        ]);
        $paymentId = $body['data']['id'];

        // A refused payment rolls its number back with it: numbers have no gaps.
        $refused = $this->payment($this->other, 1000) + ['allocations' => [
            ['charge_id' => $this->firstCharge(), 'amount' => ['amount' => 1000, 'currency' => 'EGP']],
        ]];
        [$status] = $this->call($owner, 'POST', '/payments', $refused, [], 'rcpt-key-2');
        self::assertSame(422, $status);
        [, $body] = $this->call($owner, 'POST', '/payments', $this->payment($this->other, 5000), [], 'rcpt-key-3');
        self::assertSame('RCPT-' . $this->year . '-000002', $body['data']['receipt']['number']);

        [$status, $body] = $this->call($owner, 'GET', '/receipts/' . $first['id']);
        self::assertSame(200, $status);
        $receipt = $body['data'];
        self::assertSame($paymentId, $receipt['payment_id']);
        self::assertSame(['id' => $this->renter, 'name' => 'منى'], $receipt['renter']);
        $snapshot = $receipt['snapshot'];
        self::assertSame(1, $snapshot['version']);
        self::assertSame(['name' => 'عقارات النيل', 'locale' => 'ar'], $snapshot['issuer']);
        self::assertSame([['id' => $contract, 'unit' => 'شقة 4']], $snapshot['contracts']);
        self::assertSame('2026-12-01', $snapshot['payment']['received_on']);
        self::assertSame('instapay', $snapshot['payment']['method']);
        self::assertSame(['deposit', 'rent'], array_column($snapshot['lines'], 'type'));
        self::assertSame([1000000, 200000], array_column($snapshot['lines'], 'amount'));
        self::assertSame(['شقة 4', 'شقة 4'], array_column($snapshot['lines'], 'unit'));
        self::assertSame(['2027-01-01', '2027-01-31'], [
            $snapshot['lines'][1]['period_start'], $snapshot['lines'][1]['period_end'],
        ]);
        self::assertSame(0, $snapshot['unallocated']);
        self::assertSame('أحمد المالك', $snapshot['approved_by']);

        [$status] = $this->call($owner, 'PATCH', '/renters/' . $this->renter, ['full_name' => 'منى علي']);
        self::assertSame(200, $status);
        [, $body] = $this->call($owner, 'GET', '/receipts/' . $first['id']);
        self::assertSame($receipt, $body['data'], 'Renaming the renter does not change an issued receipt.');

        self::assertSame(2, $this->rows('receipts'));
        self::assertSame(1, $this->audits('receipt.issued', $first['id']));
    }

    public function testThereIsOneReceiptPerPayment(): void
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/payments', $this->payment($this->renter, 5000), [], 'rcpt-key-4');
        $transaction = (int) $this->db->get_var($this->db->prepare(
            'SELECT transaction_id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_receipts',
            $body['data']['receipt']['id']
        ));
        $now = gmdate('Y-m-d H:i:s');
        $this->db->suppress_errors(true);
        $inserted = $this->db->insert($this->db->prefix . 'rm_receipts', [
            'public_id' => strtoupper(substr(bin2hex(random_bytes(13)), 0, 26)), 'account_id' => $this->world->a->id,
            'transaction_id' => $transaction, 'renter_id' => $this->renterId($this->renter),
            'receipt_number' => 'X-1', 'status' => 'issued', 'received_on' => '2026-12-01', 'amount' => 5000,
            'currency' => 'EGP', 'snapshot' => '{}', 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->suppress_errors(false);
        self::assertFalse($inserted, 'The database refuses a second receipt for the same payment.');
    }

    public function testTheRegisterFiltersAndARenterSeesOnlyTheirOwn(): void
    {
        $owner = $this->world->a->user('owner');
        $renter = $this->world->a->user('renter');
        $early = $this->payment($this->renter, 1000, '2026-11-01');
        [, $mine] = $this->call($owner, 'POST', '/payments', $early, [], 'register-1');
        [, $theirs] = $this->call($owner, 'POST', '/payments', $this->payment($this->other, 2000), [], 'register-2');
        $mine = $mine['data']['receipt'];
        $theirs = $theirs['data']['receipt'];

        [$status, $body] = $this->call($owner, 'GET', '/receipts');
        self::assertSame(200, $status);
        self::assertSame([$theirs['id'], $mine['id']], array_column($body['data'], 'id'), 'Newest first.');
        self::assertArrayNotHasKey('snapshot', $body['data'][0]);
        [, $body] = $this->call($owner, 'GET', '/receipts', null, ['renter_id' => $this->renter]);
        self::assertSame([$mine['id']], array_column($body['data'], 'id'));
        [, $body] = $this->call($owner, 'GET', '/receipts', null, ['from' => '2026-11-15', 'to' => '2026-12-31']);
        self::assertSame([$theirs['id']], array_column($body['data'], 'id'));
        [, $body] = $this->call($owner, 'GET', '/receipts', null, ['number' => '-000001']);
        self::assertSame([$mine['id']], array_column($body['data'], 'id'));
        [, $body] = $this->call($owner, 'GET', '/receipts', null, ['status' => 'voided']);
        self::assertSame(0, $body['meta']['total']);
        [$status, $body] = $this->call($owner, 'GET', '/receipts', null, ['status' => 'lost', 'from' => 'May']);
        self::assertSame(400, $status);
        self::assertSame(['from' => 'invalid', 'status' => 'not_allowed'], $body['error']['details']['fields']);

        [$status, $body] = $this->call($renter, 'GET', '/receipts');
        self::assertSame(200, $status);
        self::assertSame([$mine['id']], array_column($body['data'], 'id'));
        [, $body] = $this->call($renter, 'GET', '/receipts', null, ['renter_id' => $this->other]);
        self::assertSame(0, $body['meta']['total']);
        [$status] = $this->call($renter, 'GET', '/receipts/' . $mine['id']);
        self::assertSame(200, $status);
        [$status] = $this->call($renter, 'GET', '/receipts/' . $theirs['id']);
        self::assertSame(404, $status);
        [$status] = $this->call(null, 'GET', '/receipts');
        self::assertSame(401, $status);
    }

    public function testAReceiptGetsOneVerificationLinkThatOnlyPlansWithQrShow(): void
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/payments', $this->payment($this->renter, 5000), [], 'verify-1');
        $receipt = $body['data']['receipt']['id'];
        self::assertSame(0, $this->rows('receipt_verifications'), 'The token is made when the receipt is first read.');

        [$status, $body] = $this->call($owner, 'GET', '/receipts/' . $receipt);
        self::assertSame(200, $status);
        $url = (string) $body['data']['verify_url'];
        self::assertMatchesRegularExpression('#/app/verify/[A-Za-z0-9_-]{22}$#', $url);
        $token = substr($url, -22);
        [, $body] = $this->call($owner, 'GET', '/receipts/' . $receipt);
        self::assertSame($url, $body['data']['verify_url'], 'The link never changes.');
        [, $body] = $this->call($this->world->a->user('renter'), 'GET', '/receipts/' . $receipt);
        self::assertSame($url, $body['data']['verify_url'], 'The renter sees the same link on their own receipt.');

        $row = $this->db->get_row($this->db->prepare(
            'SELECT token_hash, token_sealed FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_receipt_verifications',
            $this->world->a->id
        ), ARRAY_A);
        self::assertIsArray($row);
        self::assertSame(1, $this->rows('receipt_verifications'));
        self::assertSame(hash('sha256', $token), $row['token_hash']);
        self::assertStringNotContainsString($token, (string) $row['token_sealed'], 'The token is stored sealed.');
        self::assertStringNotContainsString($token, (string) $this->db->get_var($this->db->prepare(
            'SELECT GROUP_CONCAT(CONCAT(diff_json, meta_json)) FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id
        )), 'The token never reaches the audit log.');

        [, $other] = $this->call($owner, 'POST', '/payments', $this->payment($this->other, 2000), [], 'verify-2');
        [, $body] = $this->call($owner, 'GET', '/receipts/' . $other['data']['receipt']['id']);
        self::assertNotSame($url, $body['data']['verify_url'], 'Two receipts never share a token.');

        $this->world->override($this->world->a, 'receipts.qr', 0);
        [$status, $body] = $this->call($owner, 'GET', '/receipts/' . $receipt);
        self::assertSame(200, $status);
        self::assertNull($body['data']['verify_url'], 'Without receipts.qr the link is not shown.');
        self::assertSame(2, $this->rows('receipt_verifications'), 'The stored tokens stay for when it comes back.');
    }

    public function testTheReceiptPdfIsMadeOnceKeptAsADocumentAndMadeAgainIfItsFileIsGone(): void
    {
        $owner = $this->world->a->user('owner');
        $this->contract($this->renter, 'شقة 4');
        $payment = $this->payment($this->renter, 1200000);
        [, $mine] = $this->call($owner, 'POST', '/payments', $payment, [], 'receipt-pdf-1');
        $payment = $this->payment($this->other, 5000);
        [, $theirs] = $this->call($owner, 'POST', '/payments', $payment, [], 'receipt-pdf-2');
        $receipt = $mine['data']['receipt'];

        [$file, $bytes] = $this->pdf($owner, $receipt['id']);
        self::assertStringStartsWith('%PDF-', $bytes);
        self::assertGreaterThan(1000, strlen($bytes));
        self::assertSame('application/pdf', $file->mime);
        self::assertSame($receipt['number'] . '.pdf', $file->filename);
        $row = $this->pdfRow();
        self::assertSame(['receipt_pdf', 'attached', 'receipt', '0', null], [
            $row['type'], $row['status'], $row['owner_type'], $row['internal'], $row['uploaded_by'],
        ]);
        self::assertSame((string) $this->renterId($this->renter), $row['renter_id']);
        self::assertSame(hash('sha256', $bytes), $row['checksum']);
        self::assertSame(1, $this->generated());

        [, $again] = $this->pdf($owner, $receipt['id']);
        self::assertSame($bytes, $again, 'The kept copy is served again.');
        self::assertSame(1, $this->rows('documents'));
        self::assertSame(1, $this->generated());

        $this->storage()->delete($row['storage_key']);
        [, $remade] = $this->pdf($owner, $receipt['id']);
        self::assertStringStartsWith('%PDF-', $remade);
        self::assertSame(1, $this->rows('documents'), 'The copy whose file was gone is dropped.');
        self::assertNotSame($row['storage_key'], $this->pdfRow()['storage_key']);

        $renter = $this->world->a->user('renter');
        [, $own] = $this->pdf($renter, $receipt['id']);
        self::assertStringStartsWith('%PDF-', $own);
        [$status, $body] = $this->call($renter, 'GET', '/receipts/' . $theirs['data']['receipt']['id'] . '/pdf');
        self::assertSame(404, $status);
        self::assertSame('not_found', $body['error']['code']);
        [$status] = $this->call(null, 'GET', '/receipts/' . $receipt['id'] . '/pdf');
        self::assertSame(401, $status);
        self::assertSame(1, $this->rows('documents'), 'A refused request makes no PDF.');
    }

    public function testWithReceiptsQrThePdfPrintsTheLinkAndAPdfKeptFromBeforeIsMadeAgain(): void
    {
        $owner = $this->world->a->user('owner');
        $this->contract($this->renter, 'شقة 4');
        [, $made] = $this->call($owner, 'POST', '/payments', $this->payment($this->renter, 1200000), [], 'qr-pdf-1');
        $receipt = $made['data']['receipt']['id'];

        $this->world->override($this->world->a, 'receipts.qr', 0);
        [, $plain] = $this->pdf($owner, $receipt);
        self::assertSame(0, $this->rows('receipt_verifications'), 'Without receipts.qr no token is made.');
        self::assertSame(1, $this->generated());

        $this->db->delete(FixtureSchema::table($this->db, 'account_overrides'), ['account_id' => $this->world->a->id]);
        [, $body] = $this->call($owner, 'GET', '/receipts/' . $receipt);
        self::assertNotNull($body['data']['verify_url']);
        self::assertSame(0, $this->rows('documents'), 'The PDF kept without a QR code is dropped with the new token.');

        [, $checked] = $this->pdf($owner, $receipt);
        self::assertStringStartsWith('%PDF-', $checked);
        self::assertSame(2, $this->generated());
        self::assertGreaterThan(strlen($plain) + 2000, strlen($checked), 'The QR code and the link add to the page.');
        [, $again] = $this->pdf($owner, $receipt);
        self::assertSame($checked, $again, 'The PDF with the QR code is kept and served again.');
    }

    /** @return array{0: \RentalManager\Kernel\Http\FileResponse, 1: string} */
    private function pdf(int $user, string $receipt): array
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request('GET', '/' . Route::NAMESPACE . '/receipts/' . $receipt . '/pdf');
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        $response = rest_do_request($request);
        $detail = (string) wp_json_encode($response->get_data());
        self::assertInstanceOf(StreamedRestResponse::class, $response, $detail);
        $bytes = (string) stream_get_contents($response->file->stream);
        fclose($response->file->stream);
        return [$response->file, $bytes];
    }

    /** @return array<string, mixed> */
    private function pdfRow(): array
    {
        $row = $this->db->get_row($this->db->prepare(
            'SELECT type, status, owner_type, internal, uploaded_by, renter_id, checksum, storage_key FROM %i '
                . 'WHERE account_id = %d',
            $this->documents(),
            $this->world->a->id
        ), ARRAY_A);
        self::assertIsArray($row);
        return $row;
    }

    private function generated(): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND action = %s',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            'document.generated'
        ));
    }

    private function documents(): string
    {
        return $this->db->prefix . 'rm_documents';
    }

    private function storage(): StorageInterface
    {
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $container);
        $storage = $container->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        return $storage;
    }

    private function firstCharge(): string
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'GET', '/charges', null, ['renter_id' => $this->renter]);
        return $body['data'][0]['id'];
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

    private function renterId(string $publicId): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT id FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_renters',
            $publicId
        ));
    }

    /** An active one-year contract on a new unit: a 10,000 EGP deposit and 5,000 EGP a month from 2027. */
    private function contract(string $renter, string $unitName): string
    {
        $owner = $this->world->a->user('owner');
        [, $body] = $this->call($owner, 'POST', '/units', ['name' => $unitName, 'type' => 'apartment']);
        [$status, $body] = $this->call($owner, 'POST', '/contracts', [
            'unit_id' => $body['data']['id'], 'renter_id' => $renter, 'start_date' => '2027-01-01',
            'end_date' => '2027-12-31', 'rent' => ['amount' => 500000, 'currency' => 'EGP'], 'frequency' => 1,
            'deposit' => ['amount' => 1000000, 'currency' => 'EGP'],
        ]);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $id = $body['data']['id'];
        [$status] = $this->call($owner, 'POST', '/contracts/' . $id . '/activate', [], [], 'activate-' . $id);
        self::assertSame(200, $status);
        return $id;
    }

    /** @return array<string, mixed> */
    private function payment(string $renter, int $amount, string $receivedOn = '2026-12-01'): array
    {
        return [
            'renter_id' => $renter, 'amount' => ['amount' => $amount, 'currency' => 'EGP'],
            'received_on' => $receivedOn, 'method' => 'instapay',
        ];
    }

    private function rows(string $table): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d',
            $this->db->prefix . 'rm_' . $table,
            $this->world->a->id
        ));
    }

    private function audits(string $action, string $receipt): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i a JOIN %i r ON r.id = a.entity_id WHERE a.account_id = %d AND a.action = %s'
                . ' AND r.public_id = %s',
            $this->db->prefix . 'rm_audit_log',
            $this->db->prefix . 'rm_receipts',
            $this->world->a->id,
            $action,
            $receipt
        ));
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
