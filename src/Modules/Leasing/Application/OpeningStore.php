<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use DateTimeImmutable;
use RentalManager\Modules\Leasing\Domain\OpeningBalance;

/** Port: the opening balance a draft contract of the context account carries until activation. */
interface OpeningStore
{
    public function of(int $contractId, string $currency): ?OpeningBalance;

    /** Stores the opening balance, or removes it when it is empty. */
    public function put(int $contractId, OpeningBalance $opening, ?int $actor, DateTimeImmutable $now): void;
}
