<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Clock\Clock;

/** The account's support grants for the owner's Settings and the admin's account page, newest first. */
final class ListSupportGrants
{
    public function __construct(
        private readonly SupportGrantStore $grants,
        private readonly MemberProfiles $profiles,
        private readonly Clock $clock
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function __invoke(): array
    {
        $now = $this->clock->now();
        $names = [];
        $views = [];
        foreach ($this->grants->all() as $grant) {
            $names[$grant->adminUserId] ??= $this->profiles->profile($grant->adminUserId)['display_name'];
            $views[] = SupportGrantView::of($grant, $now, $names[$grant->adminUserId]);
        }
        return $views;
    }
}
