<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Entitlements;

/**
 * The current account's effective entitlements (DOMAIN §16): an active, unexpired override if any, else the value
 * of the account's plan version. The Platform module provides it; modules check limits on create only.
 */
interface Entitlements
{
    public const UNITS_MAX = 'units.max';
    public const USERS_MAX = 'users.max';
    public const STORAGE_MB = 'storage.mb';
    public const REPORTS_ADVANCED = 'reports.advanced';
    public const RECEIPTS_QR = 'receipts.qr';

    /** A limit key's value; 0 when the account has no subscription, so nothing new can be created. */
    public function limit(string $key): int;

    /** Whether a feature key is on. */
    public function enabled(string $key): bool;
}
