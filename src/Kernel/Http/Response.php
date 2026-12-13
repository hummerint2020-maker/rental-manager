<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use InvalidArgumentException;

/** Success response: {"data": ..., "meta": {...}}. Errors are exceptions mapped by ErrorMapper. */
final class Response
{
    /**
     * @param array<string, mixed> $meta
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly mixed $data = null,
        public readonly array $meta = [],
        public readonly array $headers = []
    ) {
        if ($status < 200 || $status > 299) {
            throw new InvalidArgumentException('Responses carry 2xx statuses; throw an ApplicationError for failures.');
        }
    }

    /** @return array<string, mixed>|null */
    public function body(): ?array
    {
        if ($this->status === 204) {
            return null;
        }
        return ['data' => $this->data, 'meta' => (object) $this->meta];
    }
}
