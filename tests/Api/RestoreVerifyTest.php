<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Backup\RestoreFinding;
use RentalManager\Kernel\Backup\RestoreVerifier;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Security\FieldCipher;
use RentalManager\Kernel\Security\FieldKeys;
use RentalManager\Kernel\Storage\PrivateLocalStorage;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Storage\StorageRoot;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Files\SampleFiles;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/**
 * PLAN T11.3 restore test: a site with sealed id numbers and stored files passes `wp rm restore:verify`, and the
 * check fails, naming the record, when a restore lost a file, brought back a changed one, or brought back values
 * sealed with a key the site no longer has.
 */
final class RestoreVerifyTest extends DatabaseTestCase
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
        // Earlier tests may have cached a cipher and a storage root whose options were rolled back since; start
        // from what this site has, as a restored site would.
        $this->root()->factory(FieldCipher::class, static fn (): FieldCipher => FieldKeys::cipher());
        $this->root()->factory(
            StorageInterface::class,
            static fn (): StorageInterface => new PrivateLocalStorage(StorageRoot::location()->path)
        );
    }

    protected function tearDown(): void
    {
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        $keys = (array) $this->db->get_col($this->db->prepare('SELECT storage_key FROM %i', $this->table('documents')));
        foreach ($keys as $key) {
            $storage->delete((string) $key);
        }
        foreach ($this->temporary as $path) {
            @unlink($path);
        }
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testAWholeRestorePassesEveryCheck(): void
    {
        $this->seed();
        $findings = $this->verify();
        foreach ($findings as $finding) {
            self::assertTrue($finding->ok(), $finding->label . ': ' . implode(' ', $finding->problems));
        }
        self::assertSame(
            ['kernel.schema', 'kernel.field_key', 'kernel.storage', 'documents.files', 'renters.sealed_ids'],
            array_map(static fn (RestoreFinding $finding): string => $finding->key, $findings)
        );
        self::assertSame(1, $this->finding($findings, 'renters.sealed_ids')->checked);
        self::assertSame(2, $this->finding($findings, 'documents.files')->checked);
    }

    public function testAMissingOrChangedFileIsNamed(): void
    {
        [, $missing, $changed] = $this->seed();
        $storage = $this->root()->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        $storage->delete($this->storageKey($missing));
        // The row and the file no longer match, as when the database and the folder were copied at different times.
        $other = hash('sha256', 'other bytes');
        $this->db->update($this->table('documents'), ['checksum' => $other], ['public_id' => $changed]);

        $files = $this->finding($this->verify(), 'documents.files');
        self::assertSame(2, $files->problemCount, implode(' ', $files->problems));
        self::assertSame([
            'Document ' . $missing . ': the file is missing.',
            'Document ' . $changed . ': the file contents differ from the record.',
        ], $files->problems);
    }

    public function testAValueSealedWithAMissingKeyIsNamed(): void
    {
        [$renter] = $this->seed();
        $sealed = (string) $this->db->get_var($this->db->prepare(
            'SELECT id_number_enc FROM %i WHERE public_id = %s',
            $this->table('renters'),
            $renter
        ));
        $parts = explode('.', $sealed, 3);
        self::assertCount(3, $parts);
        $parts[1] = 'restoredkey';
        $this->db->update($this->table('renters'), ['id_number_enc' => implode('.', $parts)], ['public_id' => $renter]);

        $ids = $this->finding($this->verify(), 'renters.sealed_ids');
        self::assertSame(['Renter ' . $renter . ': the id number cannot be opened.'], $ids->problems);
        self::assertStringNotContainsString('12345', implode(' ', $ids->problems));
    }

    public function testAnAccountsRecordsAreCheckedWithinThatAccount(): void
    {
        $this->seed();
        $findings = $this->verify($this->world->b->id);
        self::assertSame(0, $this->finding($findings, 'renters.sealed_ids')->checked);
        self::assertSame(0, $this->finding($findings, 'documents.files')->checked);
    }

    /** @return array{0: string, 1: string, 2: string} renter, first document, second document */
    private function seed(): array
    {
        $manager = $this->world->a->user('manager');
        $request = $this->build($manager, 'POST', '/renters');
        $request->set_body_params([
            'party_type' => 'individual', 'full_name' => 'منى سعيد', 'mobile' => '01012345678',
            'id_number' => '29901011234567',
        ]);
        $response = rest_do_request($request);
        self::assertSame(201, $response->get_status(), (string) wp_json_encode($response->get_data()));
        $renter = (string) $response->get_data()['data']['id'];
        return [$renter, $this->upload($manager, 'a.pdf'), $this->upload($manager, 'b.pdf')];
    }

    private function upload(int $user, string $name): string
    {
        $request = $this->build($user, 'POST', '/documents');
        $request->set_body_params(['type' => 'contract']);
        $path = (string) wp_tempnam('rm-test-upload');
        file_put_contents($path, SampleFiles::pdf());
        $this->temporary[] = $path;
        $request->set_file_params(['file' => [
            'name' => $name, 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK,
            'size' => filesize($path),
        ]]);
        $response = rest_do_request($request);
        self::assertSame(201, $response->get_status(), (string) wp_json_encode($response->get_data()));
        return (string) $response->get_data()['data']['id'];
    }

    /** @return list<RestoreFinding> */
    private function verify(?int $account = null): array
    {
        $plugin = dirname(__DIR__, 2) . '/rental-manager.php';
        return (new RestoreVerifier($this->root(), new SchemaGate($plugin)))->run($account ?? $this->world->a->id);
    }

    /** @param list<RestoreFinding> $findings */
    private function finding(array $findings, string $key): RestoreFinding
    {
        foreach ($findings as $finding) {
            if ($finding->key === $key) {
                return $finding;
            }
        }
        self::fail('No finding ' . $key);
    }

    private function storageKey(string $document): string
    {
        return (string) $this->db->get_var($this->db->prepare(
            'SELECT storage_key FROM %i WHERE public_id = %s',
            $this->table('documents'),
            $document
        ));
    }

    private function build(int $user, string $method, string $path): WP_REST_Request
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->a->publicId);
        return $request;
    }

    private function root(): Container
    {
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue(Kernel::boot());
        self::assertInstanceOf(Container::class, $container);
        return $container;
    }

    private function table(string $name): string
    {
        return $this->db->prefix . 'rm_' . $name;
    }
}
