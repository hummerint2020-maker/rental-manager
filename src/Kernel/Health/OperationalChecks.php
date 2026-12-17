<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Health;

use RentalManager\Kernel\Security\FieldKeys;
use Throwable;
use wpdb;

/**
 * Cheap checks of the running site that System Health shows on every visit (PLAN T11.4): HTTPS, where the
 * encryption key lives, whether background events and daily jobs are moving, and recent server errors.
 */
final class OperationalChecks
{
    /** Events still waiting this long after they were due mean the scheduler is not running. */
    private const OUTBOX_LATE_MINUTES = 15;
    /** Daily jobs run every tick for each account day; nothing in this window means they stopped. */
    private const JOBS_WINDOW_HOURS = 26;

    /** @return list<Result> */
    public static function run(wpdb $db): array
    {
        return [self::https(), self::key(), self::outbox($db), self::jobs($db), self::errors()];
    }

    private static function https(): Result
    {
        $home = (string) home_url('/');
        $secure = str_starts_with($home, 'https://') && str_starts_with((string) site_url('/'), 'https://');
        return new Result('https', $secure ? 'pass' : 'fail', 'Site addresses use HTTPS', $home);
    }

    private static function key(): Result
    {
        $sources = FieldKeys::sources();
        if (in_array('constant', $sources, true)) {
            return new Result('field_key', 'pass', 'Encryption key set in wp-config.php');
        }
        return new Result(
            'field_key',
            'warn',
            'Encryption key set in wp-config.php',
            $sources === [] ? 'No key has been created yet' : 'The key is kept in the database'
        );
    }

    private static function outbox(wpdb $db): Result
    {
        $late = self::count(
            $db,
            "SELECT COUNT(*) FROM %i WHERE status = 'pending' AND available_at < %s",
            $db->prefix . 'rm_outbox',
            gmdate('Y-m-d H:i:s', time() - self::OUTBOX_LATE_MINUTES * 60)
        );
        if ($late === null) {
            return new Result('outbox', 'fail', 'Background events are delivered', 'Could not be read');
        }
        return new Result(
            'outbox',
            $late === 0 ? 'pass' : 'warn',
            'Background events are delivered',
            // translators: %d is a number of background events.
            $late === 0 ? '' : sprintf(__('%d events are more than 15 minutes late', 'rental-manager'), $late)
        );
    }

    private static function jobs(wpdb $db): Result
    {
        $recent = self::count(
            $db,
            'SELECT COUNT(*) FROM %i WHERE created_at >= %s',
            $db->prefix . 'rm_job_runs',
            gmdate('Y-m-d H:i:s', time() - self::JOBS_WINDOW_HOURS * 3600)
        );
        if ($recent === null) {
            return new Result('daily_jobs', 'fail', 'Daily jobs ran in the last 26 hours', 'Could not be read');
        }
        return new Result(
            'daily_jobs',
            $recent > 0 ? 'pass' : 'pending',
            'Daily jobs ran in the last 26 hours',
            $recent > 0 ? '' : 'No daily job has run yet'
        );
    }

    private static function errors(): Result
    {
        $count = ErrorLog::countSince(24);
        if ($count === null) {
            return new Result('errors', 'fail', 'No server errors in the last 24 hours', 'Could not be read');
        }
        return new Result(
            'errors',
            $count === 0 ? 'pass' : 'warn',
            'No server errors in the last 24 hours',
            // translators: %d is a number of logged errors.
            $count === 0 ? '' : sprintf(__('%d errors; see Recent errors below', 'rental-manager'), $count)
        );
    }

    private static function count(wpdb $db, string $sql, string $table, string $before): ?int
    {
        $suppress = $db->suppress_errors(true);
        try {
            $value = $db->get_var($db->prepare($sql, $table, $before));
            return $value === null ? null : (int) $value;
        } catch (Throwable) {
            return null;
        } finally {
            $db->suppress_errors($suppress);
        }
    }
}
