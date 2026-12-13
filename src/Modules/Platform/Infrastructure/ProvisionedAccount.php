<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

final class ProvisionedAccount
{
    public function __construct(
        public readonly int $id,
        public readonly string $publicId,
        public readonly string $ownerMembershipPublicId
    ) {
    }
}
