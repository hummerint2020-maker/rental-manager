<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Domain;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Effective entitlement values (DOMAIN §16): an override that is not revoked and not yet expired replaces the plan
 * value, never adds to it. When several such overrides exist for a key, the newest wins.
 */
final class EntitlementResolver
{
    public const KEYS = [
        'units.max' => self::LIMIT,
        'users.max' => self::LIMIT,
        'storage.mb' => self::LIMIT,
        'reports.advanced' => self::FLAG,
        'receipts.qr' => self::FLAG,
    ];
    public const LIMIT = 'limit';
    public const FLAG = 'flag';

    /**
     * @param array<string, int> $plan plan-version values by key
     * @param list<array{key: string, value: int, expires_at: ?DateTimeImmutable, revoked: bool}> $overrides
     *        oldest first
     * @return array<string, int> every known key, 0 where neither gives a value
     */
    public static function resolve(array $plan, array $overrides, DateTimeImmutable $now): array
    {
        $values = [];
        foreach (array_keys(self::KEYS) as $key) {
            $values[$key] = $plan[$key] ?? 0;
        }
        foreach ($overrides as $override) {
            $live = !$override['revoked'] && ($override['expires_at'] === null || $override['expires_at'] > $now);
            if ($live && array_key_exists($override['key'], $values)) {
                $values[$override['key']] = $override['value'];
            }
        }
        return $values;
    }

    public static function assertKnown(string $key): void
    {
        if (!array_key_exists($key, self::KEYS)) {
            throw new InvalidArgumentException('Unknown entitlement: ' . $key);
        }
    }
}
