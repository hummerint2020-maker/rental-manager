<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

/**
 * Port for the System Admin screens (PLAN T9.3): accounts across the platform with their subscription, and the
 * writes behind each admin action. Callers audit the change.
 */
interface AccountAdminStore
{
    public const ADMIN_STATUSES = ['active', 'suspended', 'closed'];
    public const STATUSES = ['trial', 'active', 'past_due', 'expired', 'cancelled'];

    /**
     * @param array{q?: string, admin_status?: string, plan?: string, status?: string} $filters
     * @return array{rows: list<array{id: int, public_id: string, name: string, admin_status: string,
     *     plan_code: ?string,
     *     plan_name: ?string, plan_version: ?int, status: ?string, trial_ends_at: ?string,
     *     current_period_end: ?string, created_at: string}>, total: int}
     */
    public function search(array $filters, int $page, int $perPage): array;

    /**
     * @return array{id: int, public_id: string, name: string, admin_status: string, plan_code: ?string,
     *     plan_name: ?string, plan_version: ?int, status: ?string, trial_ends_at: ?string,
     *     current_period_end: ?string, created_at: string}|null
     */
    public function find(string $publicId): ?array;

    /**
     * @return array{id: int, public_id: string, name: string, admin_status: string, plan_code: ?string,
     *     plan_name: ?string, plan_version: ?int, status: ?string, trial_ends_at: ?string,
     *     current_period_end: ?string, created_at: string}|null
     */
    public function byId(int $accountId): ?array;

    /** @return list<array{code: string, name: string, version_id: int, version: int}> latest version of each */
    public function plans(): array;

    public function setAdminStatus(int $accountId, string $status, string $now): void;

    public function extend(int $accountId, string $periodEnd, string $now): void;

    public function changePlan(int $accountId, int $planVersionId, string $now): void;

    /**
     * @return list<array{id: int, key: string, value: int, reason: string, granted_by: int,
     *     expires_at: ?string, revoked_at: ?string, created_at: string}> newest first
     */
    public function overrides(int $accountId): array;

    public function addOverride(
        int $accountId,
        string $key,
        int $value,
        string $reason,
        int $grantedBy,
        ?string $expiresAt,
        string $now
    ): int;

    /** @return bool whether a live override was revoked */
    public function revokeOverride(int $accountId, int $overrideId, int $revokedBy, string $now): bool;
}
