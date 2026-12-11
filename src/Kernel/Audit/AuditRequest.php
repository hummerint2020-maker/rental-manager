<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

use InvalidArgumentException;

final class AuditRequest
{
    public function __construct(public readonly string $id, public readonly ?string $ip)
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{1,64}$/D', $id) || ($ip !== null && !filter_var($ip, FILTER_VALIDATE_IP))) {
            throw new InvalidArgumentException('Invalid audit request identity or peer address.');
        }
    }

    public static function current(): self
    {
        $peer = $_SERVER['REMOTE_ADDR'] ?? null;
        $ip = is_string($peer) && filter_var($peer, FILTER_VALIDATE_IP) ? $peer : null;
        return new self(bin2hex(random_bytes(16)), $ip);
    }
}
