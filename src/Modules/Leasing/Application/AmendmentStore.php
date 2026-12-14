<?php

declare(strict_types=1);

namespace RentalManager\Modules\Leasing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Leasing\Domain\Amendment;

/** Port: rent amendments of the context account's contracts. */
interface AmendmentStore
{
    public function add(
        int $contractId,
        LocalDate $effectiveDate,
        Money $rent,
        int $chargesReplaced,
        ?int $createdBy,
        DateTimeImmutable $now
    ): Amendment;

    /** @return list<Amendment> oldest first */
    public function ofContract(int $contractId): array;
}
