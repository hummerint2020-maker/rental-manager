<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Entitlements;

/** Bytes of stored documents in the current account (`storage.mb`). Read by the System Admin screens. */
interface StorageMeter
{
    public function used(): int;
}
