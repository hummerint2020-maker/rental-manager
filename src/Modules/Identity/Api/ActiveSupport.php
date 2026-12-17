<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/** A System Admin's live support grant in one account (DOMAIN §17). `expiresAt` is UTC `Y-m-d H:i:s`. */
final class ActiveSupport
{
    public function __construct(
        public readonly int $accountId,
        public readonly string $grantPublicId,
        public readonly string $scope,
        public readonly string $expiresAt
    ) {
    }
}
