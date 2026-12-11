<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

interface EventListener
{
    /** @param array<string, mixed> $payload */
    public function handle(string $eventId, string $name, array $payload): void;
}
