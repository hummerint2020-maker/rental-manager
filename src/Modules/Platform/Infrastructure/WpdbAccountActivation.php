<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Platform\Application\AccountActivation;

final class WpdbAccountActivation implements AccountActivation
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table,
        private readonly Clock $clock
    ) {
    }

    public function activate(): void
    {
        $changed = $this->db->execute(
            'UPDATE %i SET admin_status = %s, updated_at = %s WHERE id = %d AND admin_status = %s',
            $this->table,
            'active',
            $this->clock->now()->format('Y-m-d H:i:s'),
            $this->context->accountId,
            AccountProvisioner::PENDING_STATUS
        );
        if ($changed !== 1) {
            throw new LogicException('Only an account that is still being created can be activated.');
        }
    }
}
