<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Infrastructure\CrossAccount;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\CrossAccount;
use RentalManager\Modules\Settings\Api\AccountLocales;

/** Reads one account's locale and currency for GET /me, after the resolver has proved the caller's membership. */
final class WpdbAccountLocales implements AccountLocales, CrossAccount
{
    public function __construct(private readonly Connection $db, private readonly string $table)
    {
    }

    public function locale(int $accountId): string
    {
        $locale = $this->db->fetchValue(
            'SELECT locale FROM %i WHERE account_id = %d',
            $this->table,
            $accountId
        );
        return is_string($locale) && $locale !== '' ? $locale : self::DEFAULT;
    }

    public function currency(int $accountId): string
    {
        $currency = $this->db->fetchValue(
            'SELECT currency FROM %i WHERE account_id = %d',
            $this->table,
            $accountId
        );
        return is_string($currency) && $currency !== '' ? $currency : self::DEFAULT_CURRENCY;
    }
}
