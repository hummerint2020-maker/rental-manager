<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Api;

/** Creates the settings row of the current account, inside the caller's unit of work. */
interface AccountSettingsInitializer
{
    public const TIMEZONE = 'Africa/Cairo';
    public const CURRENCY = 'EGP';
    public const LOCALE = 'ar';
    public const RECEIPT_PREFIX = 'RCPT-';
    public const ROUNDING_MODE = 'half_up';
    /** Minor units: 100 piastres = 1 EGP. */
    public const ROUNDING_UNIT = 100;
    public const DEFAULT_GRACE_DAYS = 0;

    public function initializeDefaults(?string $displayName = null): void;
}
