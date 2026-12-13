<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Tenancy\AccountContext;

/**
 * Runs the authorization pipeline for a non-public route and returns the caller's account context.
 * $accountPublicId is the X-RM-Account header, or null when the client sent none. $write is true for any
 * method other than GET, so the access-mode gate can reject writes on read-only accounts.
 * Implementations throw Unauthenticated (401), NotFound (404: no access to that account) or PermissionDenied (403).
 */
interface RouteAuthorizer
{
    public function authorize(
        string $permission,
        int $userId,
        ?string $accountPublicId,
        bool $write = false
    ): AccountContext;
}
