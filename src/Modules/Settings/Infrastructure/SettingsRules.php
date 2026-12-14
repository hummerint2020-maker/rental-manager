<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Infrastructure;

use RentalManager\Kernel\Money\RoundingMode;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\AccountRuleSet;
use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;
use RentalManager\Modules\Settings\Application\SettingsStore;

final class SettingsRules implements AccountRules
{
    private ?AccountRuleSet $rules = null;

    public function __construct(private readonly SettingsStore $settings)
    {
    }

    public function current(): AccountRuleSet
    {
        if ($this->rules !== null) {
            return $this->rules;
        }
        $found = $this->settings->find();
        if ($found === null) {
            return $this->rules = new AccountRuleSet(
                AccountSettingsInitializer::TIMEZONE,
                AccountSettingsInitializer::CURRENCY,
                RoundingMode::from(AccountSettingsInitializer::ROUNDING_MODE),
                AccountSettingsInitializer::ROUNDING_UNIT,
                AccountSettingsInitializer::DEFAULT_GRACE_DAYS
            );
        }
        $settings = $found[1];
        return $this->rules = new AccountRuleSet(
            $settings->timezone,
            $settings->currency,
            RoundingMode::from($settings->roundingMode),
            $settings->roundingUnit,
            $settings->defaultGraceDays
        );
    }
}
