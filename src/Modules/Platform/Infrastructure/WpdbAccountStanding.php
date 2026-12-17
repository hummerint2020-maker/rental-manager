<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Modules\Platform\Domain\AccessPolicy;

/** Reads the account row and its subscription on every call, so an admin's change applies on the next request. */
final class WpdbAccountStanding implements AccountStanding
{
    public function __construct(
        private readonly Connection $db,
        private readonly TablePrefix $prefix,
        private readonly Clock $clock,
        private readonly PlatformSettings $settings
    ) {
    }

    public function of(int $accountId): array
    {
        $row = $this->db->fetchRow(
            'SELECT a.admin_status, s.status, s.trial_ends_at, s.current_period_end FROM %i a '
                . 'LEFT JOIN %i s ON s.account_id = a.id WHERE a.id = %d',
            $this->prefix->table('accounts'),
            $this->prefix->table('subscriptions'),
            $accountId
        );
        $settings = $this->settings->all();
        $subscription = $row === null || $row['status'] === null ? null : [
            'status' => (string) $row['status'],
            'trial_ends_at' => self::time($row['trial_ends_at']),
            'current_period_end' => self::time($row['current_period_end']),
        ];
        $standing = AccessPolicy::evaluate(
            $row === null ? 'closed' : (string) $row['admin_status'],
            $subscription,
            $settings['grace_days'],
            $this->clock->now()
        );
        $banner = $standing['banner'];
        return [
            'mode' => $standing['mode'],
            'banner' => $banner === null ? null : [
                'kind' => $banner['kind'],
                'ends_at' => $banner['ends_at']?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                'message' => $settings['messages'][$banner['kind']] ?? '',
            ],
            'message' => $standing['mode'] === AccessPolicy::BLOCKED ? $settings['messages']['blocked'] : '',
        ];
    }

    private static function time(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) ? new DateTimeImmutable($value, new DateTimeZone('UTC')) : null;
    }
}
