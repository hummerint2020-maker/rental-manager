<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Clock\SystemClock;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Time\LocalDate;

final class TimeAndIdTest extends TestCase
{
    public function testDatesClampAtMonthEndAndPreserveAnchor(): void
    {
        $start = new LocalDate('2024-01-31');
        self::assertSame('2024-02-29', $start->addMonthsClamped(1)->value);
        self::assertSame('2024-03-31', $start->addMonthsClamped(2)->value);
        self::assertSame('2023-02-28', $start->addMonthsClamped(-11)->value);
        $end = new LocalDate('2024-03-01');
        self::assertSame(30, $start->daysUntil($end));
        self::assertSame(-30, $end->daysUntil($start));
        self::assertSame(-1, $start->compare($end));
        $this->expectException(InvalidArgumentException::class);
        new LocalDate('2023-02-29');
    }

    public function testDaysAndDayOfMonthHelpers(): void
    {
        $date = new LocalDate('2028-02-28');
        self::assertSame('2028-02-29', $date->addDays(1)->value);
        self::assertSame('2028-03-01', $date->addDays(2)->value);
        self::assertSame('2027-12-31', (new LocalDate('2028-01-01'))->addDays(-1)->value);
        self::assertSame(29, $date->daysInMonth());
        self::assertSame(28, (new LocalDate('2026-02-10'))->daysInMonth());
        self::assertSame('2028-02-29', $date->withDayClamped(31)->value);
        self::assertSame('2028-02-05', $date->withDayClamped(5)->value);
        $this->expectException(InvalidArgumentException::class);
        $date->withDayClamped(32);
    }

    public function testTodayUsesAccountTimezoneForTheSameInstant(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-07-01T01:00:00.123+03:00'));
        self::assertSame('UTC', $clock->now()->getTimezone()->getName());
        self::assertSame('UTC', (new SystemClock())->now()->getTimezone()->getName());
        self::assertSame('2026-07-01', $clock->today(new DateTimeZone('Africa/Cairo'))->value);
        self::assertSame('2026-06-30', $clock->today(new DateTimeZone('UTC'))->value);
    }

    public function testUlidTimestampEncodingAndIndependentRandomness(): void
    {
        $generator = new Ulid(new FrozenClock(new DateTimeImmutable('@1469918176.385')));
        $id = $generator->generate();
        self::assertSame('01ARYZ6S41', substr($id, 0, 10));
        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $id);
        self::assertNotSame($id, $generator->generate());
    }
}
