<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Isolation;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Http\RouteAuthorizer;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Tests\Support\World;

/** Resolves X-RM-Account against the two World accounts until Phase 2 provides the real pipeline. */
final class WorldAuthorizer implements RouteAuthorizer
{
    public function __construct(private readonly World $world)
    {
    }

    public function authorize(
        string $permission,
        int $userId,
        ?string $accountPublicId,
        bool $write = false
    ): AccountContext {
        if ($userId < 1) {
            throw new Unauthenticated('authentication_required');
        }
        foreach ([$this->world->a, $this->world->b] as $account) {
            $role = array_search($userId, $account->users, true);
            if ($account->publicId === $accountPublicId && is_string($role)) {
                return new AccountContext($account->id, $userId, $account->memberships[$role], $role, 'user');
            }
        }
        throw new NotFound('account_not_found');
    }
}
