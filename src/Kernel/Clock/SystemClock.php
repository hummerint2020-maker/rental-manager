<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Clock;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Time\LocalDate;

final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function today(DateTimeZone $accountTimezone): LocalDate
    {
        return new LocalDate($this->now()->setTimezone($accountTimezone)->format('Y-m-d'));
    }
}
