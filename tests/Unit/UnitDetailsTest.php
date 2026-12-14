<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Units\Domain\UnitDetails;
use RentalManager\Modules\Units\Domain\UnitLimit;

final class UnitDetailsTest extends TestCase
{
    public function testRules(): void
    {
        self::assertSame([], $this->details()->errors());
        self::assertSame([], $this->details(name: str_repeat('ش', 190))->errors());
        self::assertSame(['name' => 'too_long'], $this->details(name: str_repeat('ش', 191))->errors());
        self::assertSame(['name' => 'required'], $this->details(name: '')->errors());
        self::assertSame(['type' => 'not_allowed'], $this->details(type: 'Apartment')->errors());
        self::assertSame(['availability_flag' => 'not_allowed'], $this->details(flag: 'rented')->errors());
        self::assertSame(['address' => 'too_long'], $this->details(address: str_repeat('a', 501))->errors());
        self::assertSame(['notes' => 'too_long'], $this->details(notes: str_repeat('a', 2001))->errors());
        foreach (['apartment', 'villa', 'chalet', 'shop', 'office', 'other'] as $type) {
            self::assertSame([], $this->details(type: $type)->errors(), $type);
        }
    }

    public function testLimitAllowsBelowTheMaximumOnly(): void
    {
        self::assertTrue(UnitLimit::allows(UnitLimit::MAX - 1));
        self::assertFalse(UnitLimit::allows(UnitLimit::MAX));
        self::assertFalse(UnitLimit::allows(3, 3));
    }

    private function details(
        string $name = 'شقة',
        string $type = 'apartment',
        string $flag = 'available',
        ?string $address = null,
        ?string $notes = null
    ): UnitDetails {
        return new UnitDetails($name, $type, $flag, $address, $notes);
    }
}
