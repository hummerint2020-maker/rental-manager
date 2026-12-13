<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use RentalManager\Kernel\Http\RouteAuthorizer;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\Authorizer;
use RentalManager\Modules\Platform\Application\ResolveAccount;

/** The real route authorizer: resolve the account context, then run the Identity gates for the route. */
final class AccountResolver implements RouteAuthorizer
{
    public function __construct(private readonly ResolveAccount $resolver, private readonly Authorizer $authorizer)
    {
    }

    public function authorize(
        string $permission,
        int $userId,
        ?string $accountPublicId,
        bool $write = false
    ): AccountContext {
        $context = $this->resolver->context($userId, $accountPublicId);
        $this->authorizer->authorize($context, $permission, $write);
        return $context;
    }
}
