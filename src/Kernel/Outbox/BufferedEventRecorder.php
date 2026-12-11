<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Id\Ulid;

final class BufferedEventRecorder implements EventRecorder
{
    public function __construct(private readonly UnitOfWork $work, private readonly Ulid $ids)
    {
    }

    public function record(string $name, array $payload): string
    {
        $event = new OutboxEvent($this->ids->generate(), $name, $payload);
        $this->work->recordEvent($event);
        return $event->id;
    }
}
