<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Audit\AuditTrail;
use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Kernel\Entitlements\StaffMeter;
use RentalManager\Kernel\Entitlements\StorageMeter;
use RentalManager\Kernel\Entitlements\UnitsMeter;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\SupportRequests;
use RentalManager\Modules\Platform\Domain\EntitlementResolver;

/** What the System Admin sees for one account (PLAN T9.3): plan, access, usage against limits, overrides, support grants, audit. */
final class AccountDetail
{
    public const AUDIT_ROWS = 50;

    public function __construct(
        private readonly AccountAdminStore $store,
        private readonly AccountContext $context,
        private readonly AccountStanding $standing,
        private readonly Entitlements $entitlements,
        private readonly UnitsMeter $units,
        private readonly StaffMeter $staff,
        private readonly StorageMeter $storage,
        private readonly AuditTrail $audit,
        private readonly SupportRequests $support
    ) {
    }

    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        $account = $this->store->byId($this->context->accountId)
            ?? throw new NotFound('account_not_found', 'The account does not exist.');
        $used = [
            Entitlements::UNITS_MAX => $this->units->used(),
            Entitlements::USERS_MAX => $this->staff->used(),
            Entitlements::STORAGE_MB => (int) ceil($this->storage->used() / (1024 * 1024)),
        ];
        $limits = [];
        foreach (array_keys(EntitlementResolver::KEYS) as $key) {
            $limits[$key] = ['value' => $this->entitlements->limit($key), 'used' => $used[$key] ?? null];
        }
        return [
            'account' => $account,
            'access' => $this->standing->of($this->context->accountId),
            'limits' => $limits,
            'overrides' => $this->store->overrides($this->context->accountId),
            'plans' => $this->store->plans(),
            'audit' => $this->audit->recent(self::AUDIT_ROWS),
            'support' => $this->support->grants(),
        ];
    }
}
