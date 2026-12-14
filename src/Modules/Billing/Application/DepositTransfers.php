<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\Conflict;

/** Port: renewals that keep the deposit of the contract they renew. */
interface DepositTransfers
{
    /** @throws Conflict deposit_already_transferred */
    public function record(int $fromContractId, int $toContractId, ?int $createdBy, DateTimeImmutable $now): void;
}
