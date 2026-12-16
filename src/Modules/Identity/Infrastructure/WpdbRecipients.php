<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\Recipients;

final class WpdbRecipients implements Recipients
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $memberships
    ) {
    }

    public function staff(): array
    {
        return $this->users($this->db->fetchAll(
            'SELECT user_id FROM %i WHERE account_id = %d AND status = %s AND role IN (%s, %s) ORDER BY user_id',
            $this->memberships,
            $this->context->accountId,
            'active',
            'owner',
            'manager'
        ));
    }

    public function renterUsers(int $renterId): array
    {
        if ($renterId < 1) {
            return [];
        }
        return $this->users($this->db->fetchAll(
            'SELECT user_id FROM %i WHERE account_id = %d AND status = %s AND role = %s AND renter_id = %d '
                . 'ORDER BY user_id',
            $this->memberships,
            $this->context->accountId,
            'active',
            'renter',
            $renterId
        ));
    }

    public function email(int $userId): ?string
    {
        $member = $this->db->fetchRow(
            'SELECT id FROM %i WHERE account_id = %d AND user_id = %d AND status = %s',
            $this->memberships,
            $this->context->accountId,
            $userId,
            'active'
        );
        $user = $member === null ? false : get_userdata($userId);
        if ($user === false) {
            return null;
        }
        $email = (string) $user->user_email;
        // Logins made with a mobile number only get a placeholder address on the reserved .invalid domain.
        return is_email($email) !== false && !str_ends_with(strtolower($email), '.invalid') ? $email : null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    private function users(array $rows): array
    {
        return array_values(array_map(static fn (array $row): int => (int) $row['user_id'], $rows));
    }
}
