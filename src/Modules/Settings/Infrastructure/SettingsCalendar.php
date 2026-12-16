<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Infrastructure;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Jobs\AccountToday;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Settings\Api\AccountRules;

/** The current account's local day, from its time zone setting, for the daily jobs. */
final class SettingsCalendar implements AccountToday
{
    public function __construct(private readonly AccountRules $rules, private readonly Clock $clock)
    {
    }

    public function today(): LocalDate
    {
        return $this->clock->today(new DateTimeZone($this->rules->current()->timezone));
    }
}
