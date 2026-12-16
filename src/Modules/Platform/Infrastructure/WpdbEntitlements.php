<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Domain\EntitlementResolver;

/** The current account's entitlements, read once per scope from its subscription's plan version and overrides. */
final class WpdbEntitlements implements Entitlements
{
    /** @var array<string, int>|null */
    private ?array $values = null;

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly TablePrefix $prefix,
        private readonly Clock $clock
    ) {
    }

    public function limit(string $key): int
    {
        EntitlementResolver::assertKnown($key);
        return $this->values()[$key];
    }

    public function enabled(string $key): bool
    {
        EntitlementResolver::assertKnown($key);
        return $this->values()[$key] > 0;
    }

    /** @return array<string, int> */
    private function values(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }
        $plan = [];
        foreach (
            $this->db->fetchAll(
                'SELECT e.entitlement_key, e.value FROM %i s JOIN %i e ON e.plan_version_id = s.plan_version_id '
                    . 'WHERE s.account_id = %d',
                $this->prefix->table('subscriptions'),
                $this->prefix->table('plan_entitlements'),
                $this->context->accountId
            ) as $row
        ) {
            $plan[(string) $row['entitlement_key']] = (int) $row['value'];
        }
        $overrides = array_map(static fn (array $row): array => [
            'key' => (string) $row['entitlement_key'],
            'value' => (int) $row['value'],
            'expires_at' => $row['expires_at'] === null
                ? null : new DateTimeImmutable((string) $row['expires_at'], new DateTimeZone('UTC')),
            'revoked' => false,
        ], $this->db->fetchAll(
            'SELECT entitlement_key, value, expires_at FROM %i WHERE account_id = %d AND revoked_at IS NULL '
                . 'ORDER BY id',
            $this->prefix->table('account_overrides'),
            $this->context->accountId
        ));
        return $this->values = EntitlementResolver::resolve($plan, $overrides, $this->clock->now());
    }
}
