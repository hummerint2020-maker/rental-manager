<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Infrastructure;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;

final class WpdbAccountSettings extends TenantRepository implements AccountSettingsInitializer
{
    public function __construct(
        Connection $connection,
        AccountContext $context,
        private readonly string $table,
        private readonly Clock $clock
    ) {
        parent::__construct($connection, $context);
    }

    public function initializeDefaults(?string $displayName = null): void
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $this->insert($this->table, [
            'timezone' => self::TIMEZONE,
            'currency' => self::CURRENCY,
            'locale' => self::LOCALE,
            'receipt_prefix' => self::RECEIPT_PREFIX,
            'display_name' => $displayName,
            'rounding_mode' => self::ROUNDING_MODE,
            'rounding_unit' => self::ROUNDING_UNIT,
            'default_grace_days' => self::DEFAULT_GRACE_DAYS,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
