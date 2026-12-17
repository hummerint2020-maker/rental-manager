<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/**
 * The System Admin's side of support access for the account in scope (DOMAIN §17): ask the owner for a grant, and
 * see the account's grants. Throws ValidationFailed for a bad scope, duration or reason.
 */
interface SupportRequests
{
    /** @return string the new grant's public id */
    public function request(string $scope, int $hours, string $reason): string;

    /**
     * @return list<array<string, mixed>> newest first: id, scope, hours, reason, state, requested_by, requested_at,
     *         decided_at, expires_at, revoked_at
     */
    public function grants(): array;
}
