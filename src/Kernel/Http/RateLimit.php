<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use InvalidArgumentException;

/** Fixed-window limit per route and caller (user id, or IP for anonymous callers). */
final class RateLimit
{
    public function __construct(public readonly int $limit, public readonly int $windowSeconds)
    {
        if ($limit < 1 || $windowSeconds < 1 || $windowSeconds > 86400) {
            throw new InvalidArgumentException('A rate limit needs a positive limit and a window of up to one day.');
        }
    }
}
