<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Api;

/**
 * Who in the current account hears about something (DOMAIN §19): its staff, or the portal users of one renter.
 * Only active memberships count.
 */
interface Recipients
{
    /** @return list<int> WordPress user ids of the account's active owners and managers */
    public function staff(): array;

    /** @return list<int> WordPress user ids of the active portal logins of this renter (internal id) */
    public function renterUsers(int $renterId): array;

    /**
     * The email address of an active member of this account, or null when they have none (a login made with a
     * mobile number only) or are not a member.
     */
    public function email(int $userId): ?string;
}
