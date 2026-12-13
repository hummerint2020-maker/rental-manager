<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Id\Ulid;
use RentalManager\Modules\Identity\Application\UserAccounts;
use RuntimeException;

final class WpUserAccounts implements UserAccounts
{
    public const CLIENT_ROLE = 'rm_client';

    public function __construct(private readonly Ulid $ids)
    {
    }

    public function idByEmail(string $email): ?int
    {
        $user = get_user_by('email', $email);
        return $user === false ? null : $user->ID;
    }

    public function create(?string $email, string $displayName, string $password): int
    {
        if (get_role(self::CLIENT_ROLE) === null) {
            add_role(self::CLIENT_ROLE, 'Rental Manager client', ['read' => true]);
        }
        $key = strtolower($this->ids->generate());
        $userId = wp_insert_user([
            'user_login' => 'u-' . $key,
            'user_email' => $email ?? 'u-' . $key . '@users.invalid',
            'user_pass' => $password,
            'display_name' => $displayName,
            'nickname' => $displayName,
            'role' => self::CLIENT_ROLE,
        ]);
        if (!is_int($userId)) {
            throw new RuntimeException('The invited user could not be created.');
        }
        return $userId;
    }
}
