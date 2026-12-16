<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use DateInterval;
use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Jobs\DailyJob;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;

/**
 * Daily job that deletes the account's delivered outbox events older than KEEP_DAYS (PLAN T8.3). Dead events stay
 * for inspection, and pending ones are never touched. Deleting again finds nothing, so a rerun is harmless.
 */
final class OutboxCleanup implements DailyJob
{
    public const KEEP_DAYS = 90;
    private const BATCH = 1000;
    private const BATCHES = 20;

    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly Clock $clock,
        private readonly string $table
    ) {
    }

    public function run(LocalDate $today): void
    {
        $before = $this->clock->now()->sub(new DateInterval('P' . self::KEEP_DAYS . 'D'))
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        for ($i = 0; $i < self::BATCHES; $i++) {
            $deleted = $this->db->execute(
                "DELETE FROM %i WHERE account_id = %d AND status = 'delivered' AND updated_at < %s "
                    . 'ORDER BY id LIMIT %d',
                $this->table,
                $this->context->accountId,
                $before,
                self::BATCH
            );
            if ($deleted < self::BATCH) {
                return;
            }
        }
    }
}
