<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\ActiveMembership;
use RentalManager\Modules\Identity\Api\ActiveSupport;
use RentalManager\Modules\Identity\Api\SupportSessions;
use RentalManager\Modules\Identity\Api\UserMemberships;

/**
 * Turns the signed-in user and the X-RM-Account header into an AccountContext (PLAN T2.3).
 * No header: one active membership is used, several need the header (400). An account the user
 * has no active membership in is 404, whether it exists or not, unless the user holds a live support grant there
 * (DOMAIN §17): then the request runs as a `support` actor with manager permissions and the grant's scope.
 */
final class ResolveAccount
{
    public function __construct(
        private readonly UserMemberships $memberships,
        private readonly AccountDirectory $accounts,
        private readonly SupportSessions $support
    ) {
    }

    public function context(int $userId, ?string $accountPublicId): AccountContext
    {
        $membership = $this->membership($userId, $accountPublicId);
        if ($membership instanceof ActiveSupport) {
            return new AccountContext(
                $membership->accountId,
                $userId,
                null,
                'manager',
                'support',
                null,
                $membership->scope
            );
        }
        return new AccountContext(
            $membership->accountId,
            $userId,
            $membership->membershipId,
            $membership->role,
            'user',
            $membership->renterId
        );
    }

    /** @return list<ActiveMembership> */
    public function memberships(int $userId): array
    {
        if ($userId < 1) {
            throw new Unauthenticated('authentication_required', 'Sign in to continue.');
        }
        return $this->memberships->active($userId);
    }

    /** @return list<ActiveSupport> the user's live support grants */
    public function supportGrants(int $userId): array
    {
        return $userId < 1 ? [] : $this->support->forUser($userId);
    }

    private function membership(int $userId, ?string $accountPublicId): ActiveMembership|ActiveSupport
    {
        $memberships = $this->memberships($userId);
        if ($accountPublicId === null || $accountPublicId === '') {
            if (count($memberships) === 1) {
                return $memberships[0];
            }
            if ($memberships === []) {
                throw new NotFound('account_not_found', 'The user has no active membership.');
            }
            throw new ValidationFailed('account_required', 'Several memberships; send X-RM-Account.');
        }
        $account = preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $accountPublicId) === 1
            ? $this->accounts->findByPublicId($accountPublicId)
            : null;
        foreach ($memberships as $membership) {
            if ($account !== null && $membership->accountId === $account->id) {
                return $membership;
            }
        }
        $support = $account === null ? null : $this->support->active($userId, $account->id);
        if ($support !== null) {
            return $support;
        }
        throw new NotFound('account_not_found', 'No active membership in the requested account.');
    }
}
