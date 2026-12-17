<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Application\AccessModes;
use RentalManager\Modules\Identity\Domain\AccessModeGate;
use RentalManager\Modules\Identity\Domain\RolePermissions;
use RentalManager\Modules\Identity\Domain\Scope;

/**
 * Facade for the four-gate authorization pipeline (AGENTS.md): access mode, role permission, resource policy,
 * entitlement. Throws PermissionDenied (403), Conflict account_read_only (409) or NotFound (404).
 */
final class Authorizer
{
    public function __construct(private readonly AccessModes $modes)
    {
    }

    public function authorize(
        AccountContext $context,
        string $permission,
        bool $write = false,
        ?ResourcePolicy $resource = null,
        ?Entitlement $entitlement = null
    ): void {
        $scope = RolePermissions::scope($context->role, $permission);
        AccessModeGate::check(
            $this->modes->current($context),
            $context->role,
            $permission,
            $write,
            fn (): string => $this->modes->blockedMessage($context)
        );
        if ($context->readOnlySupport() && ($write || $permission === 'renters.sensitive.view')) {
            throw new PermissionDenied('support_read_only', 'A read-only support grant cannot do this.');
        }
        if ($scope === Scope::None) {
            throw new PermissionDenied('permission_denied', 'The role lacks ' . $permission . '.');
        }
        if ($scope === Scope::Own && $context->renterId === null) {
            throw new PermissionDenied('permission_denied', 'A renter context needs a renter id.');
        }
        if ($resource !== null && !$resource->permits($context)) {
            throw new NotFound('not_found', 'The resource is outside the caller\'s scope.');
        }
        $entitlement?->assert($context);
    }

    /** @return list<string> permissions the context's role holds, ignoring access mode */
    public function permissions(AccountContext $context): array
    {
        return RolePermissions::granted($context->role);
    }
}
