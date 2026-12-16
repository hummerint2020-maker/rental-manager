<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;

/**
 * Buffers events into the unit of work. Each payload also carries `actor_user_id`, the signed-in user who caused
 * it (absent for jobs), so listeners such as Notifications can leave the actor out.
 */
final class BufferedEventRecorder implements EventRecorder
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly Ulid $ids,
        private readonly AccountContext $context
    ) {
    }

    public function record(string $name, array $payload): string
    {
        if ($this->context->userId !== null && !array_key_exists('actor_user_id', $payload)) {
            $payload['actor_user_id'] = $this->context->userId;
        }
        $event = new OutboxEvent($this->ids->generate(), $name, $payload);
        $this->work->recordEvent($event);
        return $event->id;
    }
}
