<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use InvalidArgumentException;

/**
 * One REST route under rental-manager/v1. Every route declares exactly one of a permission or public access.
 * The handler is a controller class resolved from the request's account scope, plus a method that receives a Request.
 */
final class Route
{
    public const NAMESPACE = 'rental-manager/v1';
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public readonly string $method;

    /**
     * @param class-string $controller
     */
    public function __construct(
        string $method,
        public readonly string $path,
        public readonly string $controller,
        public readonly string $action,
        public readonly ?string $permission = null,
        public readonly bool $public = false,
        public readonly bool $idempotent = false,
        public readonly ?RateLimit $rateLimit = null
    ) {
        $this->method = strtoupper($method);
        if (!in_array($this->method, self::METHODS, true)) {
            throw new InvalidArgumentException('Unsupported route method: ' . $method);
        }
        if (preg_match('#^/[a-z0-9(]#', $path) !== 1 || str_contains($path, '//') || strlen($path) > 255) {
            throw new InvalidArgumentException('Route paths start with a slash and use lower-case plural resources.');
        }
        if ($public === ($permission !== null)) {
            throw new InvalidArgumentException(
                'A route declares exactly one of a permission or public access: ' . $this->id()
            );
        }
        if ($permission !== null && preg_match('/^[a-z][a-z_]*(\.[a-z][a-z_]*)+$/D', $permission) !== 1) {
            throw new InvalidArgumentException('Permissions are dotted lower-case names, e.g. units.view.');
        }
        if ($idempotent && ($public || $this->method === 'GET')) {
            throw new InvalidArgumentException('Only authenticated state-changing routes can require Idempotency-Key.');
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $action) !== 1 || !method_exists($controller, $action)) {
            throw new InvalidArgumentException('Route handler does not exist: ' . $controller . '::' . $action);
        }
    }

    public function id(): string
    {
        return $this->method . ' ' . $this->path;
    }
}
