<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Tenancy\AccountContext;

/** Default until Identity binds the real pipeline (T2.2/T2.3): nobody passes a non-public route. */
final class FailClosedAuthorizer implements RouteAuthorizer
{
    public function authorize(string $permission, int $userId, ?string $accountPublicId): AccountContext
    {
        if ($userId < 1) {
            throw new Unauthenticated('authentication_required', 'Sign in to continue.');
        }
        throw new PermissionDenied('authorization_unavailable', 'No authorization pipeline is installed.');
    }
}
