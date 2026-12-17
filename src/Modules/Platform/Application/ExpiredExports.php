<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Jobs\DailyJob;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Time\LocalDate;

/**
 * Daily job (PLAN T9.5): removes the ZIP of every export whose 24-hour link ran out and forgets its storage key,
 * so old exports do not stay on disk. A second run finds nothing to remove.
 */
final class ExpiredExports implements DailyJob
{
    private const BATCH = 100;

    public function __construct(
        private readonly ExportStore $exports,
        private readonly StorageInterface $storage,
        private readonly Clock $clock
    ) {
    }

    public function run(LocalDate $today): void
    {
        $now = $this->clock->now();
        foreach ($this->exports->expiredWithFiles($now, self::BATCH) as $export) {
            if ($export->storageKey !== null) {
                $this->storage->delete($export->storageKey);
            }
            $this->exports->forgetFile($export->id, $now);
        }
    }
}
