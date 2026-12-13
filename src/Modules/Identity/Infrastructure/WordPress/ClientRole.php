<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure\WordPress;

/** The WordPress role every app user gets: it can sign in and nothing else. */
final class ClientRole
{
    public const NAME = 'rm_client';
    public const CAPABILITIES = ['read' => true];

    /** Creates the role, or puts its capabilities back to exactly `read` if something widened them. */
    public static function ensure(): void
    {
        $role = get_role(self::NAME);
        if ($role === null) {
            add_role(self::NAME, 'Rental Manager client', self::CAPABILITIES);
            return;
        }
        if ($role->capabilities === self::CAPABILITIES) {
            return;
        }
        foreach (array_keys($role->capabilities) as $capability) {
            if (!isset(self::CAPABILITIES[$capability])) {
                $role->remove_cap((string) $capability);
            }
        }
        foreach (self::CAPABILITIES as $capability => $grant) {
            $role->add_cap($capability, $grant);
        }
    }

    public static function holds(\WP_User $user): bool
    {
        return in_array(self::NAME, $user->roles, true);
    }
}
