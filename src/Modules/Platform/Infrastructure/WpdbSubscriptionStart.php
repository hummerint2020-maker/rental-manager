<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Application\SubscriptionStart;

final class WpdbSubscriptionStart implements SubscriptionStart
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly TablePrefix $prefix,
        private readonly Clock $clock
    ) {
    }

    public function startTrial(): array
    {
        $version = $this->db->fetchValue(
            'SELECT v.id FROM %i v JOIN %i p ON p.id = v.plan_id WHERE p.code = %s ORDER BY v.version DESC LIMIT 1',
            $this->prefix->table('plan_versions'),
            $this->prefix->table('plans'),
            self::DEFAULT_PLAN
        );
        if ($version === null) {
            throw new LogicException('The default plan is missing; run the plugin migrations.');
        }
        $now = $this->clock->now();
        $ends = $now->modify('+' . self::TRIAL_DAYS . ' days')->format('Y-m-d H:i:s');
        $stamp = $now->format('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO %i (account_id, plan_version_id, status, trial_ends_at, current_period_end, created_at, '
                . 'updated_at) VALUES (%d, %d, %s, %s, %s, %s, %s)',
            $this->prefix->table('subscriptions'),
            $this->context->accountId,
            (int) $version,
            'trial',
            $ends,
            $ends,
            $stamp,
            $stamp
        );
        return ['plan' => self::DEFAULT_PLAN, 'status' => 'trial', 'trial_ends_at' => $ends];
    }
}
