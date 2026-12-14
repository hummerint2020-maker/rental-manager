<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;
use RentalManager\Modules\Settings\Domain\AccountSettings;

final class AccountSettingsTest extends TestCase
{
    public function testDefaultsAreValid(): void
    {
        self::assertSame([], $this->settings()->errors());
    }

    public function testEdgesOfEachRule(): void
    {
        self::assertSame([], $this->settings(prefix: 'A')->errors());
        self::assertSame([], $this->settings(prefix: 'RCPT/2027-')->errors());
        self::assertSame([], $this->settings(prefix: str_repeat('A', 20))->errors());
        self::assertSame(['receipt_prefix' => 'invalid'], $this->settings(prefix: str_repeat('A', 21))->errors());
        self::assertSame(['receipt_prefix' => 'invalid'], $this->settings(prefix: '-RCPT')->errors());
        self::assertSame(['receipt_prefix' => 'invalid'], $this->settings(prefix: "RCPT\n")->errors());
        self::assertSame([], $this->settings(grace: AccountSettings::MAX_GRACE_DAYS)->errors());
        self::assertSame(['default_grace_days' => 'not_allowed'], $this->settings(grace: -1)->errors());
        self::assertSame(['display_name' => 'too_long'], $this->settings(name: str_repeat('ب', 191))->errors());
        self::assertSame([], $this->settings(name: str_repeat('ب', 190))->errors());
        self::assertSame(['timezone' => 'not_allowed'], $this->settings(timezone: 'africa/cairo')->errors());
        self::assertSame(['timezone' => 'not_allowed'], $this->settings(timezone: 'UTC+2')->errors());
        self::assertSame([], $this->settings(timezone: 'UTC')->errors());
        self::assertSame(['currency' => 'not_allowed'], $this->settings(currency: 'KWD')->errors());
        self::assertSame(['rounding_unit' => 'not_allowed'], $this->settings(unit: 0)->errors());
    }

    private function settings(
        string $timezone = AccountSettingsInitializer::TIMEZONE,
        string $currency = AccountSettingsInitializer::CURRENCY,
        string $prefix = AccountSettingsInitializer::RECEIPT_PREFIX,
        ?string $name = null,
        int $unit = AccountSettingsInitializer::ROUNDING_UNIT,
        int $grace = AccountSettingsInitializer::DEFAULT_GRACE_DAYS
    ): AccountSettings {
        return new AccountSettings(
            $timezone,
            $currency,
            AccountSettingsInitializer::LOCALE,
            $prefix,
            $name,
            AccountSettingsInitializer::ROUNDING_MODE,
            $unit,
            $grace
        );
    }
}
