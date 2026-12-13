<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

/** Too many requests in the current window (HTTP 429 with Retry-After). */
final class RateLimited extends ApplicationError
{
    public function __construct(public readonly int $retryAfter)
    {
        if ($retryAfter < 1) {
            throw new \InvalidArgumentException('Retry-After must be positive.');
        }
        parent::__construct('rate_limited', 'Too many requests.');
    }
}
