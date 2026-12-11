<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Clock;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Time\LocalDate;

final class FrozenClock implements Clock
{
    private readonly DateTimeImmutable $instant;

    public function __construct(DateTimeImmutable $instant)
    {
        $this->instant = $instant->setTimezone(new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }

    public function today(DateTimeZone $accountTimezone): LocalDate
    {
        return new LocalDate($this->instant->setTimezone($accountTimezone)->format('Y-m-d'));
    }
}
