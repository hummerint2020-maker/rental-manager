<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use InvalidArgumentException;
use JsonException;
use RentalManager\Kernel\Audit\AuditRequest;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Errors\ApplicationError;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Health\ErrorLog;
use RentalManager\Kernel\Migrations\SchemaGate;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Declares and serves every rental-manager/v1 route. Per request, in this order: schema gate (503),
 * account_id rejection, rate limit, authorization (account context), Idempotency-Key, controller, envelope.
 */
final class Router
{
    /** @var array<string, Route> */
    private array $routes = [];

    public function __construct(private readonly Container $container, private readonly SchemaGate $schema)
    {
    }

    public function add(Route $route): void
    {
        if (isset($this->routes[$route->id()])) {
            throw new InvalidArgumentException('Duplicate route: ' . $route->id());
        }
        $this->routes[$route->id()] = $route;
    }

    /** @return array<string, Route> */
    public function routes(): array
    {
        return $this->routes;
    }

    public function register(): void
    {
        add_action('rest_api_init', [$this, 'registerRoutes']);
        add_filter('rest_pre_serve_request', [self::class, 'serve'], 10, 3);
    }

    /** Writes a download's bytes after WordPress has sent its status and headers. */
    public static function serve(mixed $served, mixed $result, mixed $request = null): mixed
    {
        if ($served || !$result instanceof StreamedRestResponse) {
            return $served;
        }
        $stream = $result->file->stream;
        try {
            if (!$request instanceof WP_REST_Request || $request->get_method() !== 'HEAD') {
                fpassthru($stream);
            }
        } finally {
            fclose($stream);
        }
        return true;
    }

    public function registerRoutes(): void
    {
        $byPath = [];
        foreach ($this->routes as $route) {
            $byPath[$route->path][] = $route;
        }
        foreach ($byPath as $path => $routes) {
            $endpoints = [];
            foreach ($routes as $route) {
                $endpoints[] = [
                    'methods' => $route->method,
                    'callback' => fn (WP_REST_Request $request): WP_REST_Response => $this->dispatch($route, $request),
                    // Authorization runs inside dispatch so every failure uses the same envelope and request id.
                    'permission_callback' => '__return_true',
                ];
            }
            register_rest_route(Route::NAMESPACE, $path, $endpoints);
        }
    }

    public function dispatch(Route $route, WP_REST_Request $wpRequest): WP_REST_Response
    {
        /** @var AuditRequest $audit */
        $audit = $this->container->get(AuditRequest::class);
        $requestId = $audit->id;
        ErrorLog::begin($requestId);
        $claim = null;
        $accountId = null;
        try {
            if (!$this->schema->isReady()) {
                return $this->unavailable($requestId);
            }
            $request = $this->request($route, $wpRequest, $audit);
            if ($route->rateLimit !== null) {
                /** @var RateLimiter $limiter */
                $limiter = $this->container->get(RateLimiter::class);
                $caller = $request->userId > 0 ? 'user:' . $request->userId : 'ip:' . ($request->ip ?? 'unknown');
                $limiter->hit($route->id() . '|' . $caller, $route->rateLimit);
            }
            $scope = $this->container;
            if ($route->permission !== null) {
                /** @var RouteAuthorizer $authorizer */
                $authorizer = $this->container->get(RouteAuthorizer::class);
                $account = $request->header('X-RM-Account');
                $context = $authorizer->authorize(
                    $route->permission,
                    $request->userId,
                    $account,
                    $route->method !== 'GET'
                );
                $accountId = $context->accountId;
                $scope = $this->container->scope($context);
            }
            if ($route->idempotent) {
                $key = self::idempotencyKey($request);
                /** @var IdempotencyStore $store */
                $store = $scope->get(IdempotencyStore::class);
                $replay = $store->claim($request->userId, $key, self::fingerprint($route, $request));
                if ($replay !== null) {
                    return $this->wpResponse($replay[0], $replay[1], ['Idempotent-Replayed' => 'true'], $requestId);
                }
                $claim = [$store, $request->userId, $key];
            }
            $controller = $scope->get($route->controller);
            $response = $controller->{$route->action}($request);
            if ($response instanceof FileResponse && $route->method === 'GET' && !$route->idempotent) {
                $streamed = new StreamedRestResponse($response);
                foreach ($response->headers() as $name => $value) {
                    $streamed->header($name, $value);
                }
                $streamed->header('X-Request-Id', $requestId);
                $streamed->header('Cache-Control', 'private, no-store');
                return $streamed;
            }
            if (!$response instanceof Response) {
                throw new RuntimeException('Controllers must return a Response: ' . $route->id());
            }
            if ($claim !== null) {
                [$store, $user, $key] = $claim;
                $claim = null;
                $store->complete($user, $key, $response->status, $response->body());
            }
            return $this->wpResponse($response->status, $response->body(), $response->headers, $requestId);
        } catch (Throwable $error) {
            if ($claim !== null) {
                try {
                    [$store, $user, $key] = $claim;
                    $store->release($user, $key);
                } catch (Throwable) {
                    // The original error matters more; an unreleased claim answers 409 rather than re-running.
                }
            }
            [$status, $body, $headers] = (new ErrorMapper())->map($error, $requestId);
            if ($status >= 500) {
                ErrorLog::exception($error, $requestId, $route->method, $route->path, $status, $accountId);
            }
            return $this->wpResponse($status, $body, $headers, $requestId);
        }
    }

    private function request(Route $route, WP_REST_Request $wpRequest, AuditRequest $audit): Request
    {
        $query = $wpRequest->get_query_params();
        /** @var mixed $json WordPress returns null when the body is not JSON. */
        $json = $wpRequest->get_json_params();
        $body = is_array($json) ? $json : [];
        if ($body === [] && in_array($route->method, ['POST', 'PUT', 'PATCH'], true)) {
            $body = $wpRequest->get_body_params();
        }
        if (!is_array($body) || array_is_list($body) && $body !== []) {
            throw new ValidationFailed('invalid_body', 'Request bodies are JSON objects.');
        }
        // AGENTS.md: the account comes only from X-RM-Account and the membership check.
        if (self::mentionsAccountId($query) || self::mentionsAccountId($body)) {
            throw new ValidationFailed('account_id_not_allowed', 'account_id is never accepted from request data.');
        }
        $headers = [];
        foreach ($wpRequest->get_headers() as $name => $values) {
            $headers[$name] = implode(', ', array_map('strval', $values));
        }
        /** @var array<string, mixed> $body */
        return new Request(
            $route->method,
            $route->path,
            $wpRequest->get_url_params(),
            $query,
            $body,
            $headers,
            get_current_user_id(),
            $audit->ip,
            $audit->id,
            self::files($wpRequest)
        );
    }

    /**
     * Single-file fields only. A file counts only when PHP received it as an upload in this request; the
     * `rm_is_uploaded_file` filter exists so tests can hand in files from disk.
     *
     * @return array<string, UploadedFile>
     */
    private static function files(WP_REST_Request $wpRequest): array
    {
        $files = [];
        foreach ($wpRequest->get_file_params() as $name => $file) {
            if (!is_string($name) || !is_array($file) || !is_string($file['tmp_name'] ?? null)) {
                continue;
            }
            $path = $file['tmp_name'];
            $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            $received = $path !== '' && (bool) apply_filters('rm_is_uploaded_file', is_uploaded_file($path), $path);
            $files[$name] = new UploadedFile(
                $received ? $path : '',
                is_string($file['name'] ?? null) ? $file['name'] : '',
                (int) ($file['size'] ?? 0),
                $received || $error !== UPLOAD_ERR_OK ? $error : UPLOAD_ERR_NO_FILE
            );
        }
        return $files;
    }

    /** @param array<array-key, mixed> $values */
    private static function mentionsAccountId(array $values): bool
    {
        foreach ($values as $name => $value) {
            if ($name === 'account_id' || (is_array($value) && self::mentionsAccountId($value))) {
                return true;
            }
        }
        return false;
    }

    private static function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if ($key === null || preg_match('/^[\x21-\x7E]{8,255}$/D', $key) !== 1) {
            throw new ValidationFailed(
                'idempotency_key_required',
                'Send an Idempotency-Key of 8 to 255 visible characters.'
            );
        }
        return $key;
    }

    private static function fingerprint(Route $route, Request $request): string
    {
        // A password re-entered to confirm a step (PLAN T5.5) must never be stored, even hashed with guessable data.
        $body = $request->body();
        unset($body['password']);
        try {
            $canonical = json_encode(
                [$route->id(), self::sorted($request->params()), self::sorted($body)],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            );
        } catch (JsonException $error) {
            throw new ValidationFailed('invalid_body', 'Request body cannot be encoded.', [], $error);
        }
        return hash('sha256', $canonical);
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    private static function sorted(array $values): array
    {
        if (!array_is_list($values)) {
            ksort($values, SORT_STRING);
        }
        foreach ($values as $name => $value) {
            if (is_array($value)) {
                $values[$name] = self::sorted($value);
            }
        }
        return $values;
    }

    private function unavailable(string $requestId): WP_REST_Response
    {
        $mapper = new ErrorMapper();
        $message = $mapper->message('schema_unavailable', 503);
        $body = ErrorMapper::envelope('schema_unavailable', $message, [], $requestId);
        return $this->wpResponse(503, $body, ['Retry-After' => '60'], $requestId);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     */
    private function wpResponse(int $status, ?array $body, array $headers, string $requestId): WP_REST_Response
    {
        $response = new WP_REST_Response($body, $status);
        foreach ($headers as $name => $value) {
            $response->header($name, $value);
        }
        $response->header('X-Request-Id', $requestId);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}
