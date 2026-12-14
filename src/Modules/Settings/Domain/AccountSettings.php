<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Domain;

use DateTimeZone;

/**
 * One account's settings (DOMAIN §20). rules() returns field => reason code for every invalid value, so the
 * API can answer all problems at once.
 */
final class AccountSettings
{
    /** ISO 4217 currencies with two minor digits; three-digit ones (KWD, BHD, OMR, JOD) wait for QUESTIONS T3.1. */
    public const CURRENCIES = ['EGP', 'SAR', 'AED', 'QAR', 'USD', 'EUR', 'GBP'];
    public const LOCALES = ['ar', 'en'];
    public const ROUNDING_MODES = ['half_up', 'half_even'];
    /** Minor units: 1 piastre up to 1 pound. */
    public const ROUNDING_UNITS = [1, 5, 10, 25, 50, 100];
    public const MAX_GRACE_DAYS = 90;
    private const RECEIPT_PREFIX = '/^[A-Z0-9][A-Z0-9\/-]{0,19}$/D';

    public function __construct(
        public readonly string $timezone,
        public readonly string $currency,
        public readonly string $locale,
        public readonly string $receiptPrefix,
        public readonly ?string $displayName,
        public readonly string $roundingMode,
        public readonly int $roundingUnit,
        public readonly int $defaultGraceDays
    ) {
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        $errors = [];
        if (!in_array($this->timezone, DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'not_allowed';
        }
        if (!in_array($this->currency, self::CURRENCIES, true)) {
            $errors['currency'] = 'not_allowed';
        }
        if (!in_array($this->locale, self::LOCALES, true)) {
            $errors['locale'] = 'not_allowed';
        }
        if (preg_match(self::RECEIPT_PREFIX, $this->receiptPrefix) !== 1) {
            $errors['receipt_prefix'] = 'invalid';
        }
        if ($this->displayName !== null && mb_strlen($this->displayName, 'UTF-8') > 190) {
            $errors['display_name'] = 'too_long';
        }
        if (!in_array($this->roundingMode, self::ROUNDING_MODES, true)) {
            $errors['rounding_mode'] = 'not_allowed';
        }
        if (!in_array($this->roundingUnit, self::ROUNDING_UNITS, true)) {
            $errors['rounding_unit'] = 'not_allowed';
        }
        if ($this->defaultGraceDays < 0 || $this->defaultGraceDays > self::MAX_GRACE_DAYS) {
            $errors['default_grace_days'] = 'not_allowed';
        }
        return $errors;
    }

    /** @return array<string, int|string|null> the API and audit shape */
    public function toArray(): array
    {
        return [
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'locale' => $this->locale,
            'receipt_prefix' => $this->receiptPrefix,
            'display_name' => $this->displayName,
            'rounding_mode' => $this->roundingMode,
            'rounding_unit' => $this->roundingUnit,
            'default_grace_days' => $this->defaultGraceDays,
        ];
    }
}
