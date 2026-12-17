<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\PermissionDenied;

/** Gate 1 of the authorization pipeline: what the account's access mode allows (DOMAIN §3). */
final class AccessModeGate
{
    /**
     * Renters keep reading their own receipts and statement (charges and payments) while blocked, and their own
     * renter record, which the app needs to find their statement.
     */
    private const BLOCKED_RENTER_READS = ['receipts.view', 'charges.view', 'payments.view', 'renters.view'];

    /** A read-only account can still export its data and answer support access (DOMAIN §3, §17). */
    private const READ_ONLY_WRITES = ['account.export', 'account.support.approve'];

    /** The owner can still take their data out of a blocked account (PLAN T9.5); the permission gate checks role. */
    private const BLOCKED_ANY = ['account.export'];

    /** @param \Closure(): string|null $supportMessage read only when the account is blocked */
    public static function check(
        AccessMode $mode,
        string $role,
        string $permission,
        bool $write,
        ?\Closure $supportMessage = null
    ): void {
        if ($mode === AccessMode::Blocked) {
            if (in_array($permission, self::BLOCKED_ANY, true)) {
                return;
            }
            if ($role === Role::Renter->value && !$write && in_array($permission, self::BLOCKED_RENTER_READS, true)) {
                return;
            }
            $message = $supportMessage === null ? '' : $supportMessage();
            throw new PermissionDenied(
                'account_blocked',
                'The account is suspended or closed.',
                $message === '' ? [] : ['support_message' => $message]
            );
        }
        if ($mode === AccessMode::ReadOnly && $write && !in_array($permission, self::READ_ONLY_WRITES, true)) {
            throw new Conflict('account_read_only', 'The account is read-only.');
        }
    }
}
