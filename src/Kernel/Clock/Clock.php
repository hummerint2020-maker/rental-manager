<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Clock;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Time\LocalDate;

interface Clock
{
    /** Current instant expressed in UTC. */
    public function now(): DateTimeImmutable;

    public function today(DateTimeZone $accountTimezone): LocalDate;
}
