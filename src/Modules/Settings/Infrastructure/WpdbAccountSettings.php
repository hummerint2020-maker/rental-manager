<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Infrastructure;

use DateTimeImmutable;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;
use RentalManager\Modules\Settings\Application\SettingsStore;
use RentalManager\Modules\Settings\Domain\AccountSettings;
use RuntimeException;

final class WpdbAccountSettings extends TenantRepository implements AccountSettingsInitializer, SettingsStore
{
    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Clock $clock
    ) {
        parent::__construct($db, $context);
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

    public function find(bool $forUpdate = false): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT id, timezone, currency, locale, receipt_prefix, display_name, rounding_mode, rounding_unit, '
                . 'default_grace_days FROM %i WHERE account_id = %d' . ($forUpdate ? ' FOR UPDATE' : ''),
            $this->table,
            $this->context->accountId
        );
        if ($row === null) {
            return null;
        }
        return [(int) $row['id'], new AccountSettings(
            (string) $row['timezone'],
            (string) $row['currency'],
            (string) $row['locale'],
            (string) $row['receipt_prefix'],
            $row['display_name'] === null ? null : (string) $row['display_name'],
            (string) $row['rounding_mode'],
            (int) $row['rounding_unit'],
            (int) $row['default_grace_days']
        )];
    }

    public function save(int $id, AccountSettings $settings, DateTimeImmutable $now): void
    {
        $changed = $this->update(
            $this->table,
            $settings->toArray() + ['updated_at' => $now->format('Y-m-d H:i:s')],
            $id
        );
        if ($changed !== 1) {
            throw new RuntimeException('The account settings could not be saved.');
        }
    }
}
