<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

use RentalManager\Kernel\Time\LocalDate;

/** Today's date in the current account's own time zone; the Settings module provides it. */
interface AccountToday
{
    public function today(): LocalDate;
}
