<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\StreamedRestResponse;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Documents\Api\DocumentRef;
use RentalManager\Modules\Documents\Api\StorageUsage;
use RentalManager\Modules\Documents\Infrastructure\DocumentSweep;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Files\SampleFiles;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

final class DocumentsTest extends DatabaseTestCase
{
    private World $world;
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
    }

    protected function tearDown(): void
    {
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        foreach (
            (array) $this->db->get_col($this->db->prepare(
                'SELECT storage_key FROM %i',
                $this->table()
            )) as $key
        ) {
            $storage->delete((string) $key);
        }
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testAnImageIsReencodedWithoutExifAndTurnedUpright(): void
    {
        [$status, $body] = $this->upload('unit_image', SampleFiles::jpegWithGps(), '../../شقة 3.php.jpg');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $document = $body['data'];
        self::assertSame(
            ['id', 'type', 'status', 'name', 'mime', 'size_bytes', 'sensitive', 'internal', 'created_at',
                'attached_at'],
            array_keys($document)
        );
        self::assertSame(
            ['unit_image', 'pending', 'شقة 3.php.jpg', 'image/jpeg', false, false, null],
            [$document['type'], $document['status'], $document['name'], $document['mime'], $document['sensitive'],
                $document['internal'], $document['attached_at']]
        );

        $bytes = $this->download($this->world->a->user('manager'), $document['id']);
        self::assertSame($document['size_bytes'], strlen($bytes));
        self::assertStringNotContainsString(SampleFiles::SECRET, $bytes);
        self::assertStringNotContainsString('Exif', $bytes);
        $size = getimagesizefromstring($bytes);
        self::assertIsArray($size);
        self::assertSame([20, 40], [$size[0], $size[1]], 'Orientation 6 is applied, then dropped.');

        $row = $this->db->get_row($this->db->prepare(
            'SELECT storage_key, checksum, sensitivity, uploaded_by FROM %i WHERE public_id = %s',
            $this->table(),
            $document['id']
        ), ARRAY_A);
        self::assertIsArray($row);
        self::assertStringStartsWith($this->world->a->publicId . '/', $row['storage_key']);
        self::assertSame(hash('sha256', $bytes), $row['checksum']);
        self::assertSame('normal', $row['sensitivity']);
        self::assertSame($this->world->a->user('manager'), (int) $row['uploaded_by']);
        self::assertSame(1, $this->auditCount('document.uploaded'));
    }

    public function testFilesThatAreNotWhatTheyClaimAreRefused(): void
    {
        $cases = [
            ['unit_image', "<?php echo 'x';", 'photo.jpg', 422, 'unsupported_file'],
            ['unit_image', "GIF89a\x01\x00\x01\x00\x00\x00\x00;", 'photo.png', 422, 'unsupported_file'],
            ['contract', "%PDX-1.4 not a pdf", 'contract.pdf', 422, 'unsupported_file'],
            ['unit_image', SampleFiles::hugePng(), 'huge.png', 422, 'image_too_large'],
            ['unit_image', SampleFiles::pdf(), 'plan.pdf', 422, 'document_type_mismatch'],
            ['receipt_pdf', SampleFiles::pdf(), 'receipt.pdf', 400, 'validation_failed'],
            ['other', '', 'empty.pdf', 422, 'unsupported_file'],
        ];
        foreach ($cases as [$type, $contents, $name, $expected, $code]) {
            [$status, $body] = $this->upload($type, $contents, $name);
            self::assertSame([$expected, $code], [$status, $body['error']['code'] ?? null], $name);
        }
        [$status, $body] = $this->upload('other', SampleFiles::pdf(), 'big.pdf', 25 * 1024 * 1024);
        self::assertSame([422, 'file_too_large'], [$status, $body['error']['code'] ?? null]);
        [$status, $body] = $this->upload('other', null, 'missing.pdf');
        self::assertSame([400, 'validation_failed'], [$status, $body['error']['code'] ?? null]);
        self::assertSame(0, (int) $this->db->get_var($this->db->prepare('SELECT COUNT(*) FROM %i', $this->table())));
    }

    public function testPdfDownloadIsAnAttachmentAndSensitiveDownloadsAreAudited(): void
    {
        [$status, $body] = $this->upload('renter_id', SampleFiles::pdf(), 'id.pdf');
        self::assertSame([400, 'required'], [$status, $body['error']['details']['fields']['consent'] ?? null]);
        self::assertSame(0, (int) $this->db->get_var($this->db->prepare('SELECT COUNT(*) FROM %i', $this->table())));

        $name = "بطاقة\n\"الهوية\".pdf";
        [$status, $body] = $this->upload('renter_id', SampleFiles::pdf(), $name, null, null, ['consent' => '1']);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        $meta = (string) $this->db->get_var($this->db->prepare(
            "SELECT meta_json FROM %i WHERE action = 'document.uploaded' ORDER BY id DESC LIMIT 1",
            $this->db->prefix . 'rm_audit_log'
        ));
        self::assertTrue(json_decode($meta, true)['storage_consent'] ?? false);
        self::assertTrue($body['data']['sensitive']);
        $id = $body['data']['id'];

        $response = $this->request($this->world->a->user('owner'), 'GET', '/documents/' . $id . '/download');
        self::assertInstanceOf(StreamedRestResponse::class, $response);
        $headers = $response->get_headers();
        self::assertSame('application/pdf', $headers['Content-Type']);
        self::assertSame('nosniff', $headers['X-Content-Type-Options']);
        self::assertSame('private, no-store', $headers['Cache-Control']);
        self::assertSame(
            'attachment; filename="file.pdf"; filename*=UTF-8\'\'' . rawurlencode('بطاقة _الهوية_.pdf'),
            $headers['Content-Disposition']
        );
        self::assertSame(SampleFiles::pdf(), (string) stream_get_contents($response->file->stream));
        fclose($response->file->stream);
        self::assertSame(1, $this->auditCount('document.downloaded'));

        [$status, $body] = $this->upload('unit_image', SampleFiles::png(), 'unit.png');
        self::assertSame(201, $status);
        $this->download($this->world->a->user('owner'), $body['data']['id']);
        self::assertSame(1, $this->auditCount('document.downloaded'), 'Ordinary files are not audited on download.');
    }

    public function testRentersCannotUploadAndSeeOnlyTheirOwnSharedDocuments(): void
    {
        $renter = $this->world->a->user('renter');
        [$status] = $this->upload('payment_proof', SampleFiles::pdf(), 'proof.pdf', null, $renter);
        self::assertSame(403, $status);

        $own = $this->uploaded('contract');
        $internal = $this->uploaded('contract');
        $other = $this->uploaded('contract');
        $pending = $this->uploaded('contract');
        $ref = $this->link($own, 'contract', 7, $this->world->a->renterId);
        self::assertSame(
            ['attached', 'contract', 7, false],
            [$ref->status, $ref->ownerType, $ref->ownerId, $ref->internal]
        );
        $this->link($internal, 'contract', 7, $this->world->a->renterId, true);
        $this->link($other, 'contract', 8, $this->world->a->renterId + 1000);

        foreach ([$own => 200, $internal => 404, $other => 404, $pending => 404] as $id => $expected) {
            [$status] = $this->call($renter, 'GET', '/documents/' . $id);
            self::assertSame($expected, $status, $id);
            $response = $this->request($renter, 'GET', '/documents/' . $id . '/download');
            self::assertSame($expected, $response->get_status(), $id);
            if ($response instanceof StreamedRestResponse) {
                fclose($response->file->stream);
            }
        }
        [$status, $body] = $this->call($this->world->a->user('manager'), 'GET', '/documents/' . $internal);
        self::assertSame([200, 'attached', true], [$status, $body['data']['status'], $body['data']['internal']]);

        // The list (PLAN T6.4): a renter sees only their own shared documents; staff see every attached one.
        self::assertSame([200, [$own], 1], $this->listed($renter));
        self::assertSame([200, [$other, $internal], 3], $this->listed($this->world->a->user('manager'), 2));
        [$status, $ids] = $this->listed($this->world->b->user('owner'), 100, $this->world->b->publicId);
        self::assertSame([200, []], [$status, array_intersect([$own, $internal, $other], $ids)]);
    }

    /** @return array{0: int, 1: list<string>, 2?: int} status, ids and total of GET /documents */
    private function listed(int $user, int $perPage = 25, ?string $account = null): array
    {
        $request = $this->build($user, 'GET', '/documents');
        $request->set_query_params(['per_page' => $perPage]);
        if ($account !== null) {
            $request->set_header('X-RM-Account', $account);
        }
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data, (string) wp_json_encode($data));
        $ids = array_column($data['data'] ?? [], 'id');
        return $account === null ? [$response->get_status(), $ids, $data['meta']['total'] ?? -1]
            : [$response->get_status(), $ids];
    }

    public function testAttachingIsOnceOnlyAndUsageCountsStoredBytes(): void
    {
        $id = $this->uploaded('expense_invoice');
        $first = $this->link($id, 'expense', 3);
        self::assertEquals($first, $this->link($id, 'expense', 3), 'The same owner again is not a change.');
        try {
            $this->link($id, 'expense', 4);
            self::fail('A document belongs to one owner.');
        } catch (\RentalManager\Kernel\Errors\Conflict $error) {
            self::assertSame('document_already_attached', $error->errorCode());
        }
        $refs = $this->scope('a')->get(DocumentLinker::class);
        self::assertInstanceOf(DocumentLinker::class, $refs);
        $ids = array_map(static fn (DocumentRef $ref): string => $ref->id, $refs->attachedTo('expense', 3));
        self::assertSame([$id], $ids);
        self::assertSame(1, $this->auditCount('document.attached'));

        $usage = $this->scope('a')->get(StorageUsage::class);
        self::assertInstanceOf(StorageUsage::class, $usage);
        $size = (int) $this->db->get_var($this->db->prepare('SELECT size_bytes FROM %i', $this->table()));
        self::assertSame($size, $usage->bytesUsed());
        $other = $this->scope('b')->get(StorageUsage::class);
        self::assertInstanceOf(StorageUsage::class, $other);
        self::assertSame(0, $other->bytesUsed());
        try {
            $this->link($id, 'expense', 3, null, false, 'b');
            self::fail('Account B cannot claim account A\'s document.');
        } catch (\RentalManager\Kernel\Errors\NotFound $error) {
            self::assertSame('document_not_found', $error->errorCode());
        }
    }

    public function testTheSweepRemovesPendingUploadsOlderThanADay(): void
    {
        $old = $this->uploaded('other');
        $kept = $this->uploaded('other');
        $attached = $this->uploaded('other');
        $this->link($attached, 'expense', 1);
        $this->db->query($this->db->prepare(
            'UPDATE %i SET created_at = %s WHERE public_id IN (%s, %s)',
            $this->table(),
            gmdate('Y-m-d H:i:s', time() - 25 * HOUR_IN_SECONDS),
            $old,
            $attached
        ));
        $key = (string) $this->db->get_var($this->db->prepare(
            'SELECT storage_key FROM %i WHERE public_id = %s',
            $this->table(),
            $old
        ));
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        self::assertTrue($storage->exists($key));

        $sweep = new DocumentSweep($this->root(), new \RentalManager\Kernel\Migrations\SchemaGate(
            dirname(__DIR__, 2) . '/rental-manager.php'
        ));
        self::assertSame(1, $sweep->run());
        self::assertFalse($storage->exists($key));
        self::assertSame(
            [$attached, $kept],
            array_values(array_intersect([$attached, $kept], (array) $this->db->get_col($this->db->prepare(
                'SELECT public_id FROM %i ORDER BY id',
                $this->table()
            ))))
        );
        self::assertSame(0, (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE public_id = %s',
            $this->table(),
            $old
        )));
        self::assertSame(1, $this->auditCount('document.purged'));
    }

    public function testUploadPastTheStorageLimitIsRefused(): void
    {
        // storage.mb 0 by override: nothing more fits, and nothing is stored or recorded.
        $this->world->override($this->world->a, 'storage.mb', 0);
        [$status, $body] = $this->upload('contract', SampleFiles::pdf(), 'lease.pdf');
        self::assertSame(422, $status, (string) wp_json_encode($body));
        self::assertSame('limit_reached', $body['error']['code']);
        self::assertSame(['key' => 'storage.mb', 'limit' => 0], $body['error']['details']);
        self::assertSame(0, (int) $this->db->get_var($this->db->prepare('SELECT COUNT(*) FROM %i', $this->table())));

        // An expired override no longer applies, so the plan's 10 GB is back.
        $this->db->query($this->db->prepare(
            'UPDATE %i SET expires_at = %s WHERE account_id = %d',
            $this->db->prefix . 'rm_account_overrides',
            gmdate('Y-m-d H:i:s', time() - 60),
            $this->world->a->id
        ));
        $this->uploaded('contract');
    }

    private function uploaded(string $type): string
    {
        [$status, $body] = $this->upload($type, SampleFiles::pdf(), $type . '.pdf');
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return (string) $body['data']['id'];
    }

    private function link(
        string $id,
        string $ownerType,
        int $ownerId,
        ?int $renterId = null,
        bool $internal = false,
        string $account = 'a'
    ): DocumentRef {
        $scope = $this->scope($account);
        $work = $scope->get(UnitOfWork::class);
        $linker = $scope->get(DocumentLinker::class);
        self::assertInstanceOf(UnitOfWork::class, $work);
        self::assertInstanceOf(DocumentLinker::class, $linker);
        $ref = $work->run(
            static fn (): DocumentRef => $linker->attach($id, $ownerType, $ownerId, $renterId, $internal)
        );
        self::assertInstanceOf(DocumentRef::class, $ref);
        return $ref;
    }

    private function scope(string $account): Container
    {
        $world = $account === 'a' ? $this->world->a : $this->world->b;
        return $this->root()->scope(new AccountContext($world->id, $world->user('owner'), null, 'owner', 'user'));
    }

    private function root(): Container
    {
        $kernel = Kernel::boot();
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue($kernel);
        self::assertInstanceOf(Container::class, $container);
        return $container;
    }

    /**
     * @param array<string, string> $fields
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function upload(
        string $type,
        ?string $contents,
        string $name,
        ?int $size = null,
        ?int $user = null,
        array $fields = []
    ): array {
        $request = $this->build($user ?? $this->world->a->user('manager'), 'POST', '/documents');
        $request->set_body_params(['type' => $type] + $fields);
        if ($contents !== null) {
            $path = (string) wp_tempnam('rm-test-upload');
            file_put_contents($path, $contents);
            $this->temporary[] = $path;
            $request->set_file_params(['file' => [
                'name' => $name, 'type' => 'image/jpeg', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK,
                'size' => $size ?? strlen($contents),
            ]]);
        }
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }

    private function download(int $user, string $id): string
    {
        $response = $this->request($user, 'GET', '/documents/' . $id . '/download');
        self::assertInstanceOf(StreamedRestResponse::class, $response, (string) wp_json_encode($response->get_data()));
        $bytes = (string) stream_get_contents($response->file->stream);
        fclose($response->file->stream);
        return $bytes;
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function call(int $user, string $method, string $path): array
    {
        $response = $this->request($user, $method, $path);
        if ($response instanceof StreamedRestResponse) {
            fclose($response->file->stream);
        }
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }

    private function request(int $user, string $method, string $path): \WP_REST_Response
    {
        return rest_do_request($this->build($user, $method, $path));
    }

    private function build(int $user, string $method, string $path): WP_REST_Request
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        return $request;
    }

    private function auditCount(string $action): int
    {
        return (int) $this->db->get_var($this->db->prepare(
            'SELECT COUNT(*) FROM %i WHERE account_id = %d AND action = %s',
            $this->db->prefix . 'rm_audit_log',
            $this->world->a->id,
            $action
        ));
    }

    private function table(): string
    {
        return $this->db->prefix . 'rm_documents';
    }
}
