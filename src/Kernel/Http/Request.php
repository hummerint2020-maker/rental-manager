<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

/** Transport-neutral request given to controllers. Never contains a client-chosen account id. */
final class Request
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * @param array<string, mixed> $params URL parameters captured by the route pattern.
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @param array<string, UploadedFile> $files
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $params = [],
        private readonly array $query = [],
        private readonly array $body = [],
        array $headers = [],
        public readonly int $userId = 0,
        public readonly ?string $ip = null,
        public readonly string $requestId = '',
        private readonly array $files = []
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower(str_replace('_', '-', $name))] = $value;
        }
        $this->headers = $normalized;
    }

    public function param(string $name): ?string
    {
        $value = $this->params[$name] ?? null;
        return is_scalar($value) ? (string) $value : null;
    }

    /** @return array<string, mixed> */
    public function params(): array
    {
        return $this->params;
    }

    /** @return array<string, mixed> */
    public function query(): array
    {
        return $this->query;
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return $this->body;
    }

    public function file(string $name): ?UploadedFile
    {
        return $this->files[$name] ?? null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
