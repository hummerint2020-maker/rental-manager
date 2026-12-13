<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Http;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Http\RouteAuthorizer;
use RentalManager\Kernel\Tenancy\AccountContext;

final class ProbeAuthorizer implements RouteAuthorizer
{
    public const ACCOUNT = '01JBBBBBBBBBBBBBBBBBBBBBBB';

    public function authorize(
        string $permission,
        int $userId,
        ?string $accountPublicId,
        bool $write = false
    ): AccountContext {
        if ($userId < 1) {
            throw new Unauthenticated('authentication_required');
        }
        if ($accountPublicId !== self::ACCOUNT) {
            throw new NotFound('account_not_found');
        }
        if ($permission === 'probe.forbidden') {
            throw new PermissionDenied('permission_denied');
        }
        return new AccountContext(7, $userId, 1, 'owner', 'user');
    }
}
