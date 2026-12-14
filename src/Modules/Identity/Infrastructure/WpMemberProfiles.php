<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Modules\Identity\Application\MemberProfiles;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;

/** WordPress display name and email, plus the mobile from rm_login_identifiers. */
final class WpMemberProfiles implements MemberProfiles
{
    public function __construct(private readonly Connection $db, private readonly string $identifiers)
    {
    }

    public function profile(int $userId): array
    {
        $user = get_userdata($userId);
        $email = $user === false ? '' : (string) $user->user_email;
        $mobile = $this->db->fetchValue(
            'SELECT value FROM %i WHERE user_id = %d AND type = %s ORDER BY id LIMIT 1',
            $this->identifiers,
            $userId,
            LoginIdentifier::MOBILE
        );
        return [
            'display_name' => $user === false ? '' : (string) $user->display_name,
            // Mobile-only logins carry a non-routable placeholder address (DOMAIN §4); it is not shown.
            'email' => $email === '' || str_ends_with($email, '@users.invalid') ? null : $email,
            'mobile' => $mobile === null ? null : (string) $mobile,
        ];
    }
}
