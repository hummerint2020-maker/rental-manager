<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Errors\RateLimited;

/** Fixed-window counters in rm_rate_limits, written outside business transactions. */
final class RateLimiter
{
    public function __construct(
        private readonly Connection $db,
        private readonly string $table,
        private readonly Clock $clock
    ) {
    }

    /** Count one hit for the bucket and throw RateLimited when the window is full. */
    public function hit(string $bucket, RateLimit $limit): void
    {
        $now = $this->clock->now()->getTimestamp();
        $window = intdiv($now, $limit->windowSeconds) * $limit->windowSeconds;
        $hash = hash('sha256', $bucket);
        // One row per bucket and window, so the counter never has to reset in place.
        $this->db->execute(
            'INSERT INTO %i (bucket, window_start, hits) VALUES (%s, %d, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
            $this->table,
            $hash,
            $window
        );
        $hits = (int) $this->db->fetchValue(
            'SELECT hits FROM %i WHERE bucket = %s AND window_start = %d',
            $this->table,
            $hash,
            $window
        );
        if ($hits > $limit->limit) {
            throw new RateLimited(max(1, $window + $limit->windowSeconds - $now));
        }
    }

    /** Remove windows that ended more than a day ago. Returns the number of rows removed. */
    public function prune(): int
    {
        return $this->db->execute(
            'DELETE FROM %i WHERE window_start < %d',
            $this->table,
            $this->clock->now()->getTimestamp() - 2 * 86400
        );
    }
}
