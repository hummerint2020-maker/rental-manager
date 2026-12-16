<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\Conflict;

/** Port: renewals that keep the deposit of the contract they renew. */
interface DepositTransfers
{
    /** The contract whose deposit moved to this one; null when none did. */
    public function from(int $toContractId): ?int;

    /** The contract this one's deposit moved to; null when it stayed. */
    public function to(int $fromContractId): ?int;

    /** @return array<int, int> every transfer of the account, to-contract by from-contract */
    public function all(): array;

    /** @throws Conflict deposit_already_transferred */
    public function record(int $fromContractId, int $toContractId, ?int $createdBy, DateTimeImmutable $now): void;
}
