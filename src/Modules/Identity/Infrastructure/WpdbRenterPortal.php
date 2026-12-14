<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Infrastructure;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\RenterInvite;
use RentalManager\Modules\Identity\Api\RenterPortal;
use RentalManager\Modules\Identity\Application\CreateRenterInvitation;

final class WpdbRenterPortal implements RenterPortal
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $memberships,
        private readonly string $invitations,
        private readonly Clock $clock,
        private readonly CreateRenterInvitation $create
    ) {
    }

    public function invite(int $renterId, ?string $email, ?string $mobile): RenterInvite
    {
        $issued = ($this->create)($renterId, $email, $mobile);
        return new RenterInvite($issued->invitation->publicId, $issued->token, $issued->invitation->expiresAt);
    }

    public function statuses(array $renterIds): array
    {
        $renterIds = array_values(array_unique(array_filter($renterIds, static fn (int $id): bool => $id > 0)));
        if ($renterIds === []) {
            return [];
        }
        $in = implode(', ', array_fill(0, count($renterIds), '%d'));
        $statuses = [];
        $invited = $this->db->fetchAll(
            'SELECT DISTINCT renter_id FROM %i WHERE account_id = %d AND status = %s AND expires_at > %s '
                . 'AND renter_id IN (' . $in . ')',
            $this->invitations,
            $this->context->accountId,
            'pending',
            InvitationRows::time($this->clock->now()),
            ...$renterIds
        );
        foreach ($invited as $row) {
            $statuses[(int) $row['renter_id']] = self::INVITED;
        }
        $active = $this->db->fetchAll(
            'SELECT DISTINCT renter_id FROM %i WHERE account_id = %d AND status = %s AND renter_id IN (' . $in . ')',
            $this->memberships,
            $this->context->accountId,
            'active',
            ...$renterIds
        );
        foreach ($active as $row) {
            $statuses[(int) $row['renter_id']] = self::ACTIVE;
        }
        return $statuses;
    }
}
