<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Renters\Domain\EmergencyContact;
use RentalManager\Modules\Renters\Domain\IdNumber;
use RentalManager\Modules\Renters\Domain\RenterDetails;

final class RenterDetailsTest extends TestCase
{
    public function testIdNumbersAreNormalizedAndOnlyTheLastFourAreKeptReadable(): void
    {
        self::assertSame('29901011234567', IdNumber::parse('2990-1011 2345 67')?->value);
        self::assertSame('29901011234567', IdNumber::parse('٢٩٩٠١٠١١٢٣٤٥٦٧')?->value);
        self::assertSame('CR1234', IdNumber::parse('cr/1234')?->value);
        self::assertSame('4567', IdNumber::parse('29901011234567')?->last4());
        self::assertNull(IdNumber::parse('123'));
        self::assertNull(IdNumber::parse(str_repeat('1', 33)));
        self::assertNull(IdNumber::parse('12#45'));
    }

    public function testEveryInvalidFieldIsReported(): void
    {
        $valid = new RenterDetails('company', 'شركة', '+201012345678', 'a@example.test', null, null);
        self::assertSame([], $valid->errors());
        $invalid = new RenterDetails(
            'trust',
            '',
            '0101',
            'nope',
            str_repeat('x', 191),
            new EmergencyContact(null, null, 'أخ')
        );
        self::assertSame([
            'party_type' => 'not_allowed', 'full_name' => 'required', 'mobile' => 'invalid', 'email' => 'invalid',
            'employer' => 'too_long', 'emergency_contact.name' => 'required',
        ], $invalid->errors());
        self::assertSame(
            ['emergency_contact.mobile' => 'invalid'],
            (new EmergencyContact('منى', '123', null))->errors()
        );
    }
}
