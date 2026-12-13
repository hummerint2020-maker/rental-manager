<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Http;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Tenancy\AccountContext;

/** Test-only controller echoing the resolved account context; never registered by the plugin. */
final class ContextProbeController extends BaseController
{
    public function __construct(private readonly AccountContext $context)
    {
    }

    public function show(Request $request): Response
    {
        return $this->ok([
            'account' => $this->context->accountId,
            'membership' => $this->context->membershipId,
            'role' => $this->context->role,
            'renter' => $this->context->renterId,
        ]);
    }
}
