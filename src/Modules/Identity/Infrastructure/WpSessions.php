<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Modules\Identity\Api\UserMemberships;
use RentalManager\Modules\Identity\Application\Sessions;
use WP_Session_Tokens;

final class WpSessions implements Sessions
{
    public function __construct(private readonly UserMemberships $memberships)
    {
    }

    public function endIfNoMemberships(int $userId): void
    {
        if ($userId < 1 || $this->memberships->active($userId) !== [] || user_can($userId, 'manage_options')) {
            return;
        }
        WP_Session_Tokens::get_instance($userId)->destroy_all();
    }
}
