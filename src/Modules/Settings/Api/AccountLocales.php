<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Api;

/** The language and currency an account's app is shown in, read before a request has an account scope. */
interface AccountLocales
{
    public const DEFAULT = 'ar';
    public const DEFAULT_CURRENCY = 'EGP';

    public function locale(int $accountId): string;

    /** The account currency, for amounts the app shows and sends (T4.6). */
    public function currency(int $accountId): string;
}
