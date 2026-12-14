<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: what the users card shows about a member's login. */
interface MemberProfiles
{
    /** @return array{display_name: string, email: ?string, mobile: ?string} */
    public function profile(int $userId): array;
}
