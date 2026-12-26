<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Http\StreamedRestResponse;
use RentalManager\Kernel\Kernel;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\Files\SampleFiles;
use RentalManager\Tests\Support\World;
use ReflectionProperty;
use WP_REST_Request;

/** /settings/logo: the owner's picture on receipts, statements and reports. */
final class AccountLogoTest extends DatabaseTestCase
{
    private World $world;

    /** @var list<string> */
    private array $temporary = [];

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('rm_is_uploaded_file', '__return_true');
        $this->world = new World($this->db);
    }

    protected function tearDown(): void
    {
        $kernel = Kernel::boot();
        $container = (new ReflectionProperty(Kernel::class, 'container'))->getValue($kernel);
        self::assertInstanceOf(Container::class, $container);
        $storage = $container->get(StorageInterface::class);
        self::assertInstanceOf(StorageInterface::class, $storage);
        $keys = (array) $this->db->get_col($this->db->prepare(
            'SELECT storage_key FROM %i',
            $this->db->prefix . 'rm_documents'
        ));
        foreach ($keys as $key) {
            $storage->delete((string) $key);
        }
        array_map('unlink', array_filter($this->temporary, 'is_file'));
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    public function testTheOwnerChoosesReplacesAndRemovesTheLogo(): void
    {
        $owner = $this->world->a->user('owner');
        self::assertSame([200, null], $this->logo('GET'));

        $first = $this->uploaded(SampleFiles::png(40, 20));
        self::assertSame([200, $first], $this->logo('PUT', $first));
        self::assertSame([200, $first], $this->logo('GET'));
        [, $body] = $this->call($owner, 'GET', '/documents/' . $first);
        self::assertSame(['account_logo', 'attached', true], [
            $body['data']['type'], $body['data']['status'], $body['data']['internal'],
        ]);

        $second = $this->uploaded(SampleFiles::png(20, 20));
        self::assertSame([200, $second], $this->logo('PUT', $second));
        self::assertSame([200, $second], $this->logo('GET'));
        [$status] = $this->call($owner, 'GET', '/documents/' . $first);
        self::assertSame(200, $status, 'A replaced logo is kept for the receipts issued under it.');

        self::assertSame([200, null], $this->logo('DELETE'));
        foreach ([$first, $second] as $id) {
            [$status] = $this->call($owner, 'GET', '/documents/' . $id);
            self::assertSame(404, $status);
        }
        self::assertSame([200, null], $this->logo('DELETE'), 'Nothing left to remove is not an error.');
    }

    public function testOnlyAPictureUploadedAsALogoIsTaken(): void
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->upload('account_logo', SampleFiles::pdf());
        self::assertGreaterThanOrEqual(400, $status, (string) wp_json_encode($body));
        self::assertLessThan(500, $status);

        [, $body] = $this->upload('unit_image', SampleFiles::png());
        [$status, $answer] = $this->call($owner, 'PUT', '/settings/logo', ['document_id' => $body['data']['id']]);
        self::assertSame([422, 'document_type_mismatch'], [$status, $answer['error']['code']]);

        [$status] = $this->call($owner, 'PUT', '/settings/logo', ['document_id' => str_repeat('A', 26)]);
        self::assertSame(404, $status);
        [$status] = $this->call($owner, 'PUT', '/settings/logo', []);
        self::assertSame(400, $status);
        self::assertSame([200, null], $this->logo('GET'));
    }

    public function testOnlyTheAccountsOwnerManagesItAndAnotherAccountNeverSeesIt(): void
    {
        $logo = $this->uploaded(SampleFiles::png());
        foreach (['manager', 'renter'] as $role) {
            $user = $this->world->a->user($role);
            foreach (['GET', 'DELETE'] as $method) {
                [$status] = $this->call($user, $method, '/settings/logo');
                self::assertSame(403, $status, $method . ' ' . $role);
            }
            [$status] = $this->call($user, 'PUT', '/settings/logo', ['document_id' => $logo]);
            self::assertSame(403, $status, $role);
        }
        [$status] = $this->call(null, 'GET', '/settings/logo');
        self::assertSame(401, $status);

        $other = $this->world->b->user('owner');
        [$status] = $this->call($other, 'PUT', '/settings/logo', ['document_id' => $logo], 'b');
        self::assertSame(404, $status);

        self::assertSame([200, $logo], $this->logo('PUT', $logo));
        [$status, $body] = $this->call($other, 'GET', '/settings/logo', null, 'b');
        self::assertSame([200, null], [$status, $body['data']['id']]);
        [$status] = $this->call($this->world->a->user('renter'), 'GET', '/documents/' . $logo);
        self::assertSame(404, $status);
    }

    public function testAReceiptKeepsTheLogoItWasIssuedUnder(): void
    {
        $plain = $this->receipt('logo-key-1');
        self::assertArrayNotHasKey('logo', $this->issuer($plain));

        $first = $this->uploaded(SampleFiles::png(200, 100));
        $this->logo('PUT', $first);
        $marked = $this->receipt('logo-key-2');
        self::assertSame($first, $this->issuer($marked)['logo']);
        $this->logo('PUT', $this->uploaded(SampleFiles::png(100, 100)));
        self::assertSame($first, $this->issuer($marked)['logo'], 'A new logo does not change an issued receipt.');
        self::assertArrayNotHasKey('logo', $this->issuer($plain));

        self::assertStringNotContainsString('/Subtype /Image', $this->pdf('/receipts/' . $plain . '/pdf'));
        self::assertStringContainsString('/Subtype /Image', $this->pdf('/receipts/' . $marked . '/pdf'));

        $third = $this->receipt('logo-key-3');
        $this->logo('DELETE');
        self::assertStringNotContainsString(
            '/Subtype /Image',
            $this->pdf('/receipts/' . $third . '/pdf'),
            'With every logo removed the receipt is printed without one.'
        );
    }

    private function receipt(string $key): string
    {
        $owner = $this->world->a->user('owner');
        [$status, $body] = $this->call($owner, 'POST', '/renters', [
            'party_type' => 'individual', 'full_name' => 'منى ' . $key,
        ], 'a', 'renter-' . $key);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        [$status, $body] = $this->call($owner, 'POST', '/payments', [
            'renter_id' => $body['data']['id'], 'amount' => ['amount' => 5000, 'currency' => 'EGP'],
            'received_on' => '2026-12-01', 'method' => 'cash',
        ], 'a', $key);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return (string) $body['data']['receipt']['id'];
    }

    /** @return array<string, mixed> */
    private function issuer(string $receipt): array
    {
        [$status, $body] = $this->call($this->world->a->user('owner'), 'GET', '/receipts/' . $receipt);
        self::assertSame(200, $status);
        return $body['data']['snapshot']['issuer'];
    }

    private function pdf(string $path): string
    {
        $response = rest_do_request($this->request($this->world->a->user('owner'), 'GET', $path, 'a'));
        self::assertInstanceOf(StreamedRestResponse::class, $response, (string) wp_json_encode($response->get_data()));
        $bytes = (string) stream_get_contents($response->file->stream);
        fclose($response->file->stream);
        self::assertStringStartsWith('%PDF-', $bytes);
        return $bytes;
    }

    /** @return array{0: int, 1: ?string} the status and the logo in use */
    private function logo(string $method, ?string $document = null): array
    {
        $body = $document === null ? null : ['document_id' => $document];
        [$status, $answer] = $this->call($this->world->a->user('owner'), $method, '/settings/logo', $body);
        return [$status, $answer['data']['id'] ?? null];
    }

    private function uploaded(string $picture): string
    {
        [$status, $body] = $this->upload('account_logo', $picture);
        self::assertSame(201, $status, (string) wp_json_encode($body));
        return (string) $body['data']['id'];
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function upload(string $type, string $contents): array
    {
        $request = $this->request($this->world->a->user('owner'), 'POST', '/documents', 'a');
        $path = (string) wp_tempnam('rm-test-logo');
        file_put_contents($path, $contents);
        $this->temporary[] = $path;
        $request->set_body_params(['type' => $type]);
        $request->set_file_params(['file' => [
            'name' => 'logo.png', 'type' => 'image/png', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK,
            'size' => strlen($contents),
        ]]);
        return $this->answer($request);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function call(
        ?int $user,
        string $method,
        string $path,
        ?array $body = null,
        string $account = 'a',
        ?string $key = null
    ): array {
        $request = $this->request($user ?? 0, $method, $path, $account);
        if ($key !== null) {
            $request->set_header('Idempotency-Key', $key);
        }
        if ($body !== null) {
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode((object) $body));
        }
        return $this->answer($request);
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function answer(WP_REST_Request $request): array
    {
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }

    private function request(int $user, string $method, string $path, string $account): WP_REST_Request
    {
        wp_set_current_user($user);
        $request = new WP_REST_Request($method, '/' . Route::NAMESPACE . $path);
        $request->set_header('X-RM-Account', $this->world->{$account}->publicId);
        return $request;
    }
}
