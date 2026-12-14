<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Time;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class LocalDate
{
    public function __construct(public readonly string $value)
    {
        if (
            preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts) !== 1
            || (int) $parts[1] < 1000 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            throw new InvalidArgumentException('Expected a valid YYYY-MM-DD in the database DATE range.');
        }
    }

    public function addMonthsClamped(int $months): self
    {
        [$year, $month, $day] = array_map('intval', explode('-', $this->value));
        $index = $year * 12 + $month - 1;
        if ($months < 1000 * 12 - $index || $months > 10000 * 12 - 1 - $index) {
            throw new InvalidArgumentException('Month offset exceeds the database DATE range.');
        }
        $index += $months;
        $year = intdiv($index, 12);
        $month = $index % 12 + 1;
        while (!checkdate($month, $day, $year)) {
            --$day;
        }
        return new self(sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    public function addDays(int $days): self
    {
        $date = (new DateTimeImmutable($this->value, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $days));
        return new self($date->format('Y-m-d'));
    }

    /** The number of days in this date's month. */
    public function daysInMonth(): int
    {
        return (int) (new DateTimeImmutable($this->value, new DateTimeZone('UTC')))->format('t');
    }

    /** The same month, on $day or on the month's last day when it is shorter. */
    public function withDayClamped(int $day): self
    {
        if ($day < 1 || $day > 31) {
            throw new InvalidArgumentException('Expected a day of the month from 1 to 31.');
        }
        return new self(substr($this->value, 0, 8) . sprintf('%02d', min($day, $this->daysInMonth())));
    }

    public function daysUntil(self $other): int
    {
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($this->value, $utc);
        $end = new DateTimeImmutable($other->value, $utc);
        return (int) $start->diff($end)->format('%r%a');
    }

    public function compare(self $other): int
    {
        return $this->value <=> $other->value;
    }
}
