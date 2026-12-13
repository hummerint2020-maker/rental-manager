<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\FailClosedAuthorizer;
use RentalManager\Kernel\Http\Input;
use RentalManager\Kernel\Http\ListQuery;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Http\AccountProbeController;
use RentalManager\Tests\Support\Http\PublicProbeController;

final class HttpTest extends TestCase
{
    public function testRouteDeclaresExactlyOneOfPermissionOrPublic(): void
    {
        $route = new Route('get', '/probes', AccountProbeController::class, 'list', 'probes.view');
        self::assertSame('GET /probes', $route->id());
        self::assertSame('GET', $route->method);
        self::assertTrue((new Route('GET', '/ping', PublicProbeController::class, 'ping', public: true))->public);
    }

    /** @return array<string, list<mixed>> */
    public static function invalidRoutes(): array
    {
        $probe = AccountProbeController::class;
        return [
            'neither' => ['GET', '/probes', $probe, 'list', null, false, false],
            'both' => ['GET', '/probes', $probe, 'list', 'probes.view', true, false],
            'flat permission' => ['GET', '/probes', $probe, 'list', 'probes', false, false],
            'upper permission' => ['GET', '/probes', $probe, 'list', 'Probes.View', false, false],
            'missing handler' => ['GET', '/probes', $probe, 'missing', 'probes.view', false, false],
            'bad method' => ['HEAD', '/probes', $probe, 'list', 'probes.view', false, false],
            'bad path' => ['GET', 'probes', $probe, 'list', 'probes.view', false, false],
            'idempotent get' => ['GET', '/probes', $probe, 'list', 'probes.view', false, true],
            'idempotent public' => ['POST', '/ping', PublicProbeController::class, 'ping', null, true, true],
        ];
    }

    /** @param class-string $controller */
    #[DataProvider('invalidRoutes')]
    public function testInvalidRoutesAreRejected(
        string $method,
        string $path,
        string $controller,
        string $action,
        ?string $permission,
        bool $public,
        bool $idempotent
    ): void {
        $this->expectException(InvalidArgumentException::class);
        new Route($method, $path, $controller, $action, $permission, $public, $idempotent);
    }

    public function testInputCollectsEveryFieldErrorAtOnce(): void
    {
        $input = (new Input([
            'name' => str_repeat('ب', 21), 'count' => '12', 'flag' => 'yes', 'kind' => 'other',
            'day' => '2026-02-30', 'price' => ['amount' => 10.5, 'currency' => 'EGP'], 'extra' => 1,
        ]))->only('name', 'count', 'flag', 'kind', 'day', 'price', 'note');
        self::assertNull($input->string('name', true, 20));
        self::assertSame(12, $input->int('count', true, 1, 99));
        self::assertNull($input->bool('flag'));
        self::assertNull($input->enum('kind', ['a', 'b']));
        self::assertNull($input->date('day'));
        self::assertNull($input->money('price'));
        self::assertNull($input->string('note'));
        try {
            $input->validate();
            self::fail('Expected a validation failure.');
        } catch (ValidationFailed $error) {
            self::assertSame('validation_failed', $error->errorCode());
            self::assertSame([
                'day' => 'invalid', 'extra' => 'unknown', 'flag' => 'invalid', 'kind' => 'not_allowed',
                'name' => 'too_long', 'note' => 'required', 'price' => 'invalid',
            ], $error->details()['fields']);
        }
    }

    public function testInputAcceptsValidValues(): void
    {
        $input = new Input([
            'name' => '  شقة ٣  ', 'count' => 3, 'flag' => false, 'kind' => 'a', 'day' => '2026-02-28',
            'price' => ['amount' => 150000, 'currency' => 'EGP'], 'optional' => null,
        ]);
        self::assertSame('شقة ٣', $input->string('name'));
        self::assertSame(3, $input->int('count', true, 1, 3));
        self::assertFalse($input->bool('flag'));
        self::assertSame('a', $input->enum('kind', ['a']));
        self::assertSame('2026-02-28', $input->date('day')?->value);
        self::assertSame(150000, $input->money('price')?->amount);
        self::assertNull($input->string('optional', false));
        $input->validate();
    }

    public function testMoneyMustBePositiveUnlessAllowed(): void
    {
        $zero = ['amount' => 0, 'currency' => 'EGP'];
        $input = new Input(['price' => $zero, 'refund' => $zero]);
        self::assertNull($input->money('price'));
        self::assertSame(0, $input->money('refund', true, false)?->amount);
        $this->expectException(ValidationFailed::class);
        $input->validate();
    }

    public function testPageRequestDefaultsAndLimits(): void
    {
        $page = PageRequest::fromQuery([]);
        self::assertSame([1, 25, 0], [$page->page, $page->perPage, $page->offset()]);
        $page = PageRequest::fromQuery(['page' => '3', 'per_page' => '100']);
        self::assertSame(200, $page->offset());
        self::assertSame(['page' => 3, 'per_page' => 100, 'total' => 7], $page->meta(7));
        foreach ([['page' => '0'], ['page' => '-1'], ['per_page' => '101'], ['page' => 'x']] as $query) {
            try {
                PageRequest::fromQuery($query);
                self::fail('Expected a validation failure for ' . json_encode($query));
            } catch (ValidationFailed $error) {
                self::assertArrayHasKey(array_key_first($query), $error->details()['fields']);
            }
        }
    }

    public function testListQueryUsesWhitelistsOnly(): void
    {
        $query = ListQuery::parse(
            ['filter' => ['status' => 'open', 'q' => 'Nasr'], 'sort' => '-due_date'],
            ['status' => ['open', 'paid'], 'q' => null],
            ['due_date'],
            'due_date'
        );
        self::assertSame(['status' => 'open', 'q' => 'Nasr'], $query->filters);
        self::assertSame(['due_date', true], [$query->sort, $query->descending]);

        $default = ListQuery::parse([], [], ['created_at'], '-created_at');
        self::assertSame(['created_at', true, 1], [$default->sort, $default->descending, $default->page->page]);

        try {
            ListQuery::parse(['filter' => 'x', 'sort' => 'id; DROP'], [], ['created_at'], 'created_at');
            self::fail('Expected a validation failure.');
        } catch (ValidationFailed $error) {
            self::assertSame(['filter' => 'invalid', 'sort' => 'not_allowed'], $error->details()['fields']);
        }
    }

    public function testRequestHeadersAreCaseInsensitiveAndResponsesUseTheEnvelope(): void
    {
        $request = new Request('POST', '/probes', [], [], [], ['idempotency_key' => 'abc'], 3);
        self::assertSame('abc', $request->header('Idempotency-Key'));
        self::assertNull($request->header('X-RM-Account'));

        $response = new Response(200, ['id' => 1], ['total' => 1]);
        self::assertEquals(['data' => ['id' => 1], 'meta' => (object) ['total' => 1]], $response->body());
        self::assertNull((new Response(204))->body());
    }

    public function testFailClosedAuthorizerNeverGrantsAccess(): void
    {
        $authorizer = new FailClosedAuthorizer();
        try {
            $authorizer->authorize('units.view', 0, null);
            self::fail('Anonymous callers must be rejected.');
        } catch (Unauthenticated $error) {
            self::assertSame('authentication_required', $error->errorCode());
        }
        $this->expectException(PermissionDenied::class);
        $authorizer->authorize('units.view', 5, '01JBBBBBBBBBBBBBBBBBBBBBBB');
    }
}
