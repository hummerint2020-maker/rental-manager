<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

use InvalidArgumentException;

/**
 * Static role × permission map from DOMAIN §2. Accountants read the money side and change nothing; of the
 * documents they open only payment proofs and expense invoices. Renter grants
 * are Scope::Own: the resource policy and RenterScope queries still have to limit them to rows tied to the renter's
 * own renter_id.
 */
final class RolePermissions
{
    private const A = Scope::Account;
    private const O = Scope::Own;
    private const N = Scope::None;

    /** Columns: owner, manager, accountant, renter. */
    private const MAP = [
        'units.view' => [self::A, self::A, self::A, self::O],
        'units.manage' => [self::A, self::A, self::N, self::N],
        'renters.view' => [self::A, self::A, self::A, self::O],
        'renters.manage' => [self::A, self::A, self::N, self::N],
        'renters.sensitive.view' => [self::A, self::A, self::N, self::O],
        'contracts.view' => [self::A, self::A, self::A, self::O],
        'contracts.manage' => [self::A, self::A, self::N, self::N],
        'charges.view' => [self::A, self::A, self::A, self::O],
        'charges.manage' => [self::A, self::A, self::N, self::N],
        'payments.view' => [self::A, self::A, self::A, self::O],
        'payments.submit' => [self::N, self::N, self::N, self::O],
        'payments.approve' => [self::A, self::A, self::N, self::N],
        'payments.reverse' => [self::A, self::N, self::N, self::N],
        'receipts.view' => [self::A, self::A, self::A, self::O],
        'deposits.view' => [self::A, self::A, self::A, self::N],
        'deposits.manage' => [self::A, self::A, self::N, self::N],
        'expenses.view' => [self::A, self::A, self::A, self::N],
        'expenses.manage' => [self::A, self::A, self::N, self::N],
        'maintenance.view' => [self::A, self::A, self::N, self::O],
        'maintenance.create' => [self::A, self::A, self::N, self::O],
        'maintenance.manage' => [self::A, self::A, self::N, self::N],
        // Accountants: payment proofs and expense invoices only (Documents\Application\DocumentAccess).
        'documents.view' => [self::A, self::A, self::A, self::O],
        'documents.manage' => [self::A, self::A, self::N, self::N],
        'reports.view' => [self::A, self::A, self::A, self::N],
        'notifications.view' => [self::A, self::A, self::N, self::O],
        'activity.view' => [self::A, self::A, self::N, self::N],
        'account.users.manage' => [self::A, self::N, self::N, self::N],
        'account.settings.manage' => [self::A, self::N, self::N, self::N],
        'account.export' => [self::A, self::N, self::N, self::N],
        'account.support.approve' => [self::A, self::N, self::N, self::N],
    ];

    /** Unknown roles (system_admin, typos) get nothing; unknown permissions are a programming error. */
    public static function scope(string $role, string $permission): Scope
    {
        if (!array_key_exists($permission, self::MAP)) {
            throw new InvalidArgumentException('Unknown permission: ' . $permission);
        }
        return match (Role::tryFrom($role)) {
            Role::Owner => self::MAP[$permission][0],
            Role::Manager => self::MAP[$permission][1],
            Role::Accountant => self::MAP[$permission][2],
            Role::Renter => self::MAP[$permission][3],
            null => Scope::None,
        };
    }

    /** @return list<string> */
    public static function permissions(): array
    {
        return array_keys(self::MAP);
    }

    /** @return list<string> permissions the role holds at any scope, in map order */
    public static function granted(string $role): array
    {
        return array_values(array_filter(
            self::permissions(),
            static fn (string $permission): bool => self::scope($role, $permission) !== Scope::None
        ));
    }
}
