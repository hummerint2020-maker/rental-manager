<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Api;

/** The account's storage use for `storage.mb` (DOMAIN §16); Billing reads it from here once T9.1 arrives. */
interface StorageUsage
{
    public function bytesUsed(): int;
}
