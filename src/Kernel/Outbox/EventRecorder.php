<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

interface EventRecorder
{
    /** @param array<string, mixed> $payload */
    public function record(string $name, array $payload): string;
}
