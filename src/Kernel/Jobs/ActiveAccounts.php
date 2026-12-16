<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

/** Cross-account reader of account ids that daily jobs run for; the Platform module provides it. */
interface ActiveAccounts
{
    /** @return list<int> active account ids greater than $afterId, ascending */
    public function after(int $afterId, int $limit): array;
}
