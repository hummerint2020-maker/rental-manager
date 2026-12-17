<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Domain\AdminChange;

/**
 * The System Admin's changes to one account (PLAN T9.3, DOMAIN §16). Runs in the account's scope with the admin as a
 * `system_admin` actor; every change needs a reason and is audited with it. There is no payment gateway, so an
 * admin extends a subscription by hand.
 */
final class ManageAccount
{
    public function __construct(
        private readonly AccountAdminStore $store,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly AccountContext $context,
        private readonly Clock $clock
    ) {
    }

    /** Active until the end of $until (UTC); a trial or a lapsed subscription becomes active. */
    public function extend(string $until, string $reason): void
    {
        $now = $this->clock->now();
        self::fail(AdminChange::reason($reason) + AdminChange::futureDay('until', $until, $now, false));
        $end = AdminChange::endOfDay($until)?->format('Y-m-d H:i:s') ?? '';
        $before = $this->account();
        $this->work->run(function () use ($before, $end, $reason, $now): void {
            $this->store->extend($this->context->accountId, $end, $now->format('Y-m-d H:i:s'));
            $this->audit->record(
                'subscription.extended',
                'account',
                $this->context->accountId,
                ['status' => $before['status'], 'current_period_end' => $before['current_period_end']],
                ['status' => 'active', 'current_period_end' => $end],
                ['reason' => trim($reason)]
            );
        });
    }

    public function changePlan(string $code, string $reason): void
    {
        $plan = null;
        foreach ($this->store->plans() as $candidate) {
            $plan = $candidate['code'] === $code ? $candidate : $plan;
        }
        self::fail(AdminChange::reason($reason) + ($plan === null ? ['plan' => 'unknown'] : []));
        /** @var array{code: string, name: string, version_id: int, version: int} $plan */
        $before = $this->account();
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $this->work->run(function () use ($before, $plan, $reason, $now): void {
            $this->store->changePlan($this->context->accountId, $plan['version_id'], $now);
            $this->audit->record(
                'subscription.plan_changed',
                'account',
                $this->context->accountId,
                ['plan' => $before['plan_code'], 'version' => $before['plan_version']],
                ['plan' => $plan['code'], 'version' => $plan['version']],
                ['reason' => trim($reason)]
            );
        });
    }

    public function suspend(string $reason): void
    {
        $this->adminStatus('suspended', 'account.suspended', $reason);
    }

    public function reactivate(string $reason): void
    {
        $this->adminStatus('active', 'account.reactivated', $reason);
    }

    /** An override replaces the plan value until $expires ends ('' for no end) or it is revoked. */
    public function grantOverride(string $key, string $value, string $expires, string $reason): void
    {
        $now = $this->clock->now();
        self::fail(
            AdminChange::reason($reason)
                + AdminChange::override($key, $value)
                + AdminChange::futureDay('expires_at', $expires, $now, true)
        );
        $end = $expires === '' ? null : AdminChange::endOfDay($expires)?->format('Y-m-d H:i:s');
        $this->work->run(function () use ($key, $value, $end, $reason, $now): void {
            $id = $this->store->addOverride(
                $this->context->accountId,
                $key,
                (int) $value,
                trim($reason),
                (int) $this->context->userId,
                $end,
                $now->format('Y-m-d H:i:s')
            );
            $this->audit->record(
                'override.granted',
                'account_override',
                $id,
                [],
                ['key' => $key, 'value' => (int) $value, 'expires_at' => $end],
                ['reason' => trim($reason)]
            );
        });
    }

    public function revokeOverride(int $overrideId, string $reason): void
    {
        self::fail(AdminChange::reason($reason));
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $this->work->run(function () use ($overrideId, $reason, $now): void {
            $revoked = $this->store->revokeOverride(
                $this->context->accountId,
                $overrideId,
                (int) $this->context->userId,
                $now
            );
            if (!$revoked) {
                throw new NotFound('not_found', 'No live override with this id in the account.');
            }
            $this->audit->record(
                'override.revoked',
                'account_override',
                $overrideId,
                ['revoked_at' => null],
                ['revoked_at' => $now],
                ['reason' => trim($reason)]
            );
        });
    }

    private function adminStatus(string $status, string $action, string $reason): void
    {
        self::fail(AdminChange::reason($reason));
        $before = $this->account();
        if ($before['admin_status'] === $status) {
            return;
        }
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $this->work->run(function () use ($before, $status, $action, $reason, $now): void {
            $this->store->setAdminStatus($this->context->accountId, $status, $now);
            $this->audit->record(
                $action,
                'account',
                $this->context->accountId,
                ['admin_status' => $before['admin_status']],
                ['admin_status' => $status],
                ['reason' => trim($reason)]
            );
        });
    }

    /**
     * @return array{id: int, public_id: string, name: string, admin_status: string, plan_code: ?string,
     *     plan_name: ?string, plan_version: ?int, status: ?string, trial_ends_at: ?string,
     *     current_period_end: ?string, created_at: string}
     */
    private function account(): array
    {
        return $this->store->byId($this->context->accountId)
            ?? throw new NotFound('account_not_found', 'The account does not exist.');
    }

    /** @param array<string, string> $errors */
    private static function fail(array $errors): void
    {
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
    }
}
