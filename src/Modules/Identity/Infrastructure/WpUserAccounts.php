<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Id\Ulid;
use RentalManager\Modules\Identity\Application\UserAccounts;
use RentalManager\Modules\Identity\Infrastructure\WordPress\ClientRole;
use RuntimeException;

final class WpUserAccounts implements UserAccounts
{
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
        ClientRole::ensure();
        $key = strtolower($this->ids->generate());
        $userId = wp_insert_user([
            'user_login' => 'u-' . $key,
            'user_email' => $email ?? 'u-' . $key . '@users.invalid',
            'user_pass' => $password,
            'display_name' => $displayName,
            'nickname' => $displayName,
            'role' => ClientRole::NAME,
        ]);
        if (!is_int($userId)) {
            throw new RuntimeException('The invited user could not be created.');
        }
        return $userId;
    }
}
