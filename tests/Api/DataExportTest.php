<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use DateTimeImmutable;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\StreamedRestResponse;
use RentalManager\Kernel\Jobs\JobRunner;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Outbox\DueEvents;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Platform\Application\ExpiredExports;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;
use WP_REST_Response;
use ZipArchive;

/** The owner's data export (PLAN T9.5): a background ZIP of CSVs and documents, downloadable for 24 hours. */
final class DataExportTest extends DatabaseTestCase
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
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testTheOwnerExportsTheAccountAsAZipOfCsvsAndDocuments(): void
    {
        $owner = $this->world->a->user('owner');
        $this->renter($this->world->a->id, '=HYPERLINK("x")');
        $this->renter($this->world->b->id, 'Renter Bee');
        $document = $this->document('عقد الإيجار', 'PDF bytes of A');

        [$status, $body] = $this->call($owner, 'POST', '/exports', ['include_documents' => true]);
        self::assertSame(202, $status);
        self::assertSame(['pending', true], [$body['data']['state'], $body['data']['include_documents']]);
        $export = $body['data']['id'];
        [$status, $body] = $this->call($owner, 'POST', '/exports', []);
        self::assertSame([409, 'export_in_progress'], [$status, $body['error']['code']]);
        foreach (['manager', 'renter'] as $role) {
            [$status, $body] = $this->call($this->world->a->user($role), 'POST', '/exports', []);
            self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']], $role);
            self::assertSame(403, $this->call($this->world->a->user($role), 'GET', '/exports')[0], $role);
        }
        self::assertSame(404, $this->call($owner, 'GET', '/exports/' . $export . '/download')[0], 'Not built yet.');

        $this->deliver();
        [$status, $body] = $this->call($owner, 'GET', '/exports');
        self::assertSame(200, $status);
        $item = $body['data'][0];
        self::assertSame([$export, 'ready'], [$item['id'], $item['state']]);
        self::assertGreaterThan(0, $item['size_bytes']);
        $hours = ((new DateTimeImmutable($item['expires_at']))->getTimestamp() - time()) / 3600;
        self::assertEqualsWithDelta(24, $hours, 0.1);

        [$status, $body] = $this->call($this->world->a->user('manager'), 'GET', '/exports/' . $export . '/download');
        self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']]);
        $files = $this->unzip($this->download($owner, $export));
        $folder = 'rental-manager-export-' . gmdate('Y-m-d') . '/';
        foreach (['README.txt', 'units.csv', 'renters.csv', 'charges.csv', 'documents.csv', 'activity.csv'] as $name) {
            self::assertArrayHasKey($folder . $name, $files, $name);
        }
        $renters = $files[$folder . 'renters.csv'];
        self::assertStringStartsWith("\u{FEFF}id,public_id,party_type,full_name,", $renters);
        self::assertStringContainsString('"\'=HYPERLINK(""x"")"', $renters, 'Formulas are kept as text.');
        self::assertStringContainsString(',4321,', $renters);
        self::assertStringNotContainsString('sealed-secret', $renters);
        self::assertStringNotContainsString('id_number_enc', $renters);
        self::assertStringNotContainsString('account_id', $renters);
        self::assertStringNotContainsString('Renter Bee', implode('', $files), 'Account B never leaks in.');
        self::assertStringNotContainsString('storage_key', $files[$folder . 'documents.csv']);
        self::assertSame('PDF bytes of A', $files[$folder . 'documents/' . $document . '-عقد الإيجار.pdf']);
        self::assertSame(1, $this->auditCount('export.requested'));
        self::assertSame(1, $this->auditCount('export.downloaded'));

        [$status] = $this->call(
            $this->world->b->user('owner'),
            'GET',
            '/exports/' . $export . '/download',
            null,
            $this->world->b->publicId
        );
        self::assertSame(404, $status, 'Another account cannot download it.');
    }

    public function testAnExportWithoutDocumentsAndItsExpiry(): void
    {
        $owner = $this->world->a->user('owner');
        $this->document('Private', 'secret file');
        [, $body] = $this->call($owner, 'POST', '/exports', []);
        $export = $body['data']['id'];
        $this->deliver();
        $files = $this->unzip($this->download($owner, $export));
        foreach (array_keys($files) as $name) {
            self::assertStringNotContainsString('/documents/', $name);
        }

        $row = ['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)];
        $this->db->update($this->db->prefix . 'rm_exports', $row, ['public_id' => $export]);
        [, $body] = $this->call($owner, 'GET', '/exports');
        self::assertSame(['expired', null], [$body['data'][0]['state'], $body['data'][0]['size_bytes']]);
        self::assertSame(404, $this->call($owner, 'GET', '/exports/' . $export . '/download')[0]);
        $key = (string) $this->db->get_var($this->db->prepare(
            'SELECT storage_key FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_exports',
            $export
        ));
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        self::assertTrue($storage->exists($key));

        $scope = $this->root()->scope(new AccountContext($this->world->a->id, null, null, 'system', 'job'));
        $sweep = $scope->get(ExpiredExports::class);
        self::assertInstanceOf(ExpiredExports::class, $sweep);
        $sweep->run(new LocalDate(gmdate("Y-m-d")));
        $sweep->run(new LocalDate(gmdate("Y-m-d")));
        self::assertFalse($storage->exists($key), 'The daily job removes the expired file.');
        self::assertNull($this->db->get_var($this->db->prepare(
            'SELECT storage_key FROM %i WHERE public_id = %s',
            $this->db->prefix . 'rm_exports',
            $export
        )));

        $this->db->update($this->db->prefix . 'rm_exports', ['created_at' => gmdate('Y-m-d H:i:s', time() - 90000),
            'status' => 'pending', 'expires_at' => null], ['public_id' => $export]);
        [, $body] = $this->call($owner, 'GET', '/exports');
        self::assertSame('failed', $body['data'][0]['state']);
        self::assertSame(202, $this->call($owner, 'POST', '/exports', [])[0], 'A failed export does not block.');
    }

    public function testTheOwnerExportsWhileReadOnlyOrBlocked(): void
    {
        $owner = $this->world->a->user('owner');
        $this->db->update($this->db->prefix . 'rm_subscriptions', [
            'status' => 'expired', 'trial_ends_at' => null, 'current_period_end' => null,
        ], ['account_id' => $this->world->a->id]);
        [, $body] = $this->call($owner, 'POST', '/exports', []);
        self::assertSame('pending', $body['data']['state']);
        $this->deliver();

        $this->db->update($this->db->prefix . 'rm_accounts', ['admin_status' => 'suspended'], [
            'id' => $this->world->a->id,
        ]);
        self::assertSame(403, $this->call($owner, 'GET', '/units')[0]);
        [$status, $body] = $this->call($owner, 'GET', '/exports');
        self::assertSame([200, 'ready'], [$status, $body['data'][0]['state']]);
        $this->unzip($this->download($owner, $body['data'][0]['id']));
        self::assertSame(202, $this->call($owner, 'POST', '/exports', [])[0]);
        [$status, $body] = $this->call($this->world->a->user('manager'), 'GET', '/exports');
        self::assertSame([403, 'permission_denied'], [$status, $body['error']['code']], 'Export stays owner-only.');
    }

    private function renter(int $account, string $name): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_renters', [
            'public_id' => '01DXR' . strtoupper(bin2hex(random_bytes(10))) . 'A', 'account_id' => $account,
            'party_type' => 'individual', 'full_name' => $name, 'id_number_enc' => 'sealed-secret',
            'id_number_last4' => '4321', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function document(string $name, string $contents): string
    {
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        $key = $storage->storeContents($this->world->a->publicId, $contents);
        $publicId = '01DXP' . strtoupper(bin2hex(random_bytes(10))) . 'A';
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert($this->db->prefix . 'rm_documents', [
            'public_id' => $publicId, 'account_id' => $this->world->a->id, 'type' => 'contract',
            'sensitivity' => 'normal', 'status' => 'attached', 'storage_key' => $key, 'mime' => 'application/pdf',
            'size_bytes' => strlen($contents), 'name' => $name, 'checksum' => str_repeat('0', 64),
            'owner_type' => null, 'owner_id' => null, 'renter_id' => null, 'internal' => 0,
            'created_at' => $now, 'attached_at' => $now, 'updated_at' => $now,
        ]);
        return $publicId;
    }

    /** @return array<string, string> */
    private function unzip(string $bytes): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'rm-test-zip-');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $files[$name] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($path);
        return $files;
    }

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

    private function root(): Container
    {
        $root = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $root);
        return $root;
    }

    private function download(int $user, string $export): string
    {
        $response = $this->request($user, 'GET', '/exports/' . $export . '/download');
        self::assertInstanceOf(StreamedRestResponse::class, $response, (string) wp_json_encode($response->get_data()));
        self::assertSame('application/zip', $response->file->mime);
        $bytes = (string) stream_get_contents($response->file->stream);
        fclose($response->file->stream);
        return $bytes;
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

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(int $user, string $method, string $path, ?array $body = null, ?string $account = null): array
    {
        $response = $this->request($user, $method, $path, $body, $account);
        if ($response instanceof StreamedRestResponse) {
            fclose($response->file->stream);
        }
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }

    /** @param array<string, mixed>|null $body */
    private function request(
        int $user,
        string $method,
        string $path,
        ?array $body = null,
        ?string $account = null
    ): WP_REST_Response {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $account ?? $this->world->a->publicId);
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($body));
        }
        return rest_do_request($request);
    }
}
