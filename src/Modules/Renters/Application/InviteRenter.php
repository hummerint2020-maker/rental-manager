<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Identity\Api\RenterInvite;
use RentalManager\Modules\Identity\Api\RenterPortal;

/**
 * POST /renters/{id}/invite: a portal invitation to the renter's own email and/or mobile (DOMAIN §4). The owner
 * shares the returned link; accepting it ties the new member to this renter record.
 */
final class InviteRenter
{
    public function __construct(private readonly RenterAccess $access, private readonly RenterPortal $portal)
    {
    }

    public function __invoke(string $publicId): RenterInvite
    {
        $renter = $this->access->load($publicId);
        if ($renter->archived()) {
            throw new DomainRuleException('renter_archived', 'Restore the renter before inviting them.');
        }
        if ($renter->details->email === null && $renter->details->mobile === null) {
            throw ValidationFailed::fields(['contact' => 'required']);
        }
        return $this->portal->invite($renter->id, $renter->details->email, $renter->details->mobile);
    }
}
