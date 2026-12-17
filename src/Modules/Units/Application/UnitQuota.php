<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Application;

use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Entitlements\UnitsMeter;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Sequences\Sequences;
use RentalManager\Modules\Units\Domain\UnitLimit;

/**
 * Checks `units.max` inside the caller's Unit of Work. The lock is the account's `units.quota` sequence row, so
 * two concurrent creates in one account run one after the other.
 */
final class UnitQuota implements UnitsMeter
{
    public function __construct(
        private readonly Sequences $locks,
        private readonly UnitStore $units,
        private readonly Entitlements $entitlements
    ) {
    }

    /** Lock, then check. Take the lock before any unit row lock, so lock order stays quota → unit. */
    public function reserve(): void
    {
        $this->lock();
        $this->check();
    }

    public function lock(): void
    {
        $this->locks->next('units.quota', 'lock');
    }

    public function used(): int
    {
        return $this->units->countActive();
    }

    public function check(): void
    {
        $limit = $this->entitlements->limit(Entitlements::UNITS_MAX);
        if (!UnitLimit::allows($this->units->countActive(), $limit)) {
            throw new DomainRuleException(
                'limit_reached',
                'The account has reached its unit limit.',
                ['key' => Entitlements::UNITS_MAX, 'limit' => $limit]
            );
        }
    }
}
