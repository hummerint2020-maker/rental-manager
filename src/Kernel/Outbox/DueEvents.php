<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

interface DueEvents
{
    /** @return list<array{account_id: int, event_id: int}> */
    public function nextBatch(): array;
}
