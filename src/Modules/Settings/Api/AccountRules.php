<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Api;

/** Reads the current account's rules; an account with no settings row yet gets the defaults. */
interface AccountRules
{
    public function current(): AccountRuleSet;
}
