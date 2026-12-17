<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Backup;

/** Every account id, whatever its status, so a restore check also covers blocked accounts; Platform provides it. */
interface AccountIds
{
    /** @return list<int> account ids greater than $afterId, ascending */
    public function anyAfter(int $afterId, int $limit): array;
}
