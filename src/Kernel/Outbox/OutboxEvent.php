<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use InvalidArgumentException;

final class OutboxEvent
{
    public readonly string $payloadJson;

    /** @param array<string, mixed> $payload */
    public function __construct(public readonly string $id, public readonly string $name, array $payload)
    {
        if (
            !preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $name)
            || !preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $id)
        ) {
            throw new InvalidArgumentException('Invalid event name or ULID.');
        }
        $this->payloadJson = json_encode((object) $payload, JSON_THROW_ON_ERROR);
    }
}
