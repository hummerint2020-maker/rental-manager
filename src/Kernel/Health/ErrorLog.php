<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Health;

use Throwable;

/**
 * The plugin's server error log (PLAN T11.4), kept in `rm_error_log` and shown on System Health. It records REST
 * requests that answered 5xx and PHP errors raised in the plugin's own files, each tied to the request id the client
 * saw. Writing never throws: a site whose database is down still answers, and the line also goes to PHP's log.
 * Messages are cut to 1,000 characters and file paths are kept relative to the plugin folder.
 */
final class ErrorLog
{
    public const TABLE = 'rm_error_log';
    private const KEEP_DAYS = 30;
    private const MAX_PER_REQUEST = 20;
    private const MAX_MESSAGE = 1000;

    private static ?string $requestId = null;
    private static int $written = 0;
    private static bool $pruned = false;
    private static bool $writing = false;

    /** Called by the router when a REST request starts, so PHP errors raised during it carry its id. */
    public static function begin(string $requestId): void
    {
        self::$requestId = $requestId;
        self::$written = 0;
    }

    public static function requestId(): ?string
    {
        return self::$requestId;
    }

    public static function exception(
        Throwable $error,
        string $requestId,
        string $method,
        string $route,
        int $status,
        ?int $accountId
    ): void {
        self::record([
            'source' => 'rest', 'level' => 'error', 'request_id' => $requestId, 'method' => $method,
            'route' => $route, 'status' => $status, 'account_id' => $accountId, 'error_class' => $error::class,
            'message' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine(),
        ]);
    }

    /**
     * @param array{source: string, level: string, error_class: string, message: string, request_id?: ?string,
     *     method?: ?string, route?: ?string, status?: ?int, account_id?: ?int, file?: ?string, line?: ?int} $entry
     */
    public static function record(array $entry): void
    {
        global $wpdb;
        if (self::$writing || self::$written >= self::MAX_PER_REQUEST || !isset($wpdb)) {
            return;
        }
        self::$writing = true;
        try {
            $table = $wpdb->prefix . self::TABLE;
            $now = time();
            $suppress = $wpdb->suppress_errors(true);
            try {
                $wpdb->insert($table, [
                    'occurred_at' => gmdate('Y-m-d H:i:s', $now),
                    'source' => substr($entry['source'], 0, 8),
                    'level' => substr($entry['level'], 0, 16),
                    'request_id' => $entry['request_id'] ?? self::$requestId,
                    'method' => isset($entry['method']) ? substr($entry['method'], 0, 8) : null,
                    'route' => isset($entry['route']) ? mb_substr($entry['route'], 0, 191) : null,
                    'status' => $entry['status'] ?? null,
                    'account_id' => $entry['account_id'] ?? null,
                    'error_class' => mb_substr($entry['error_class'], 0, 191),
                    'message' => mb_substr($entry['message'], 0, self::MAX_MESSAGE),
                    'file' => isset($entry['file']) ? mb_substr(self::relative($entry['file']), 0, 255) : null,
                    'line' => $entry['line'] ?? null,
                ]);
                self::$written++;
                if (!self::$pruned) {
                    self::$pruned = true;
                    $wpdb->query($wpdb->prepare(
                        'DELETE FROM %i WHERE occurred_at < %s LIMIT 500',
                        $table,
                        gmdate('Y-m-d H:i:s', $now - self::KEEP_DAYS * 86400)
                    ));
                }
            } finally {
                $wpdb->suppress_errors($suppress);
            }
        } catch (Throwable) {
            // The log is best effort; error_log() below still keeps the line.
        } finally {
            self::$writing = false;
        }
    }

    /**
     * The newest entries, newest first.
     *
     * @return list<array<string, string|null>>
     */
    public static function recent(int $limit = 50): array
    {
        global $wpdb;
        $suppress = $wpdb->suppress_errors(true);
        try {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT occurred_at, source, level, request_id, method, route, status, error_class, message, file, line'
                    . ' FROM %i ORDER BY id DESC LIMIT %d',
                $wpdb->prefix . self::TABLE,
                $limit
            ), ARRAY_A);
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        return is_array($rows) ? array_values($rows) : [];
    }

    /** How many entries arrived in the last $hours hours, or null when the table cannot be read. */
    public static function countSince(int $hours): ?int
    {
        global $wpdb;
        $suppress = $wpdb->suppress_errors(true);
        try {
            $count = $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE occurred_at >= %s',
                $wpdb->prefix . self::TABLE,
                gmdate('Y-m-d H:i:s', time() - $hours * 3600)
            ));
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        return $count === null ? null : (int) $count;
    }

    public static function relative(string $file): string
    {
        $plugin = dirname(__DIR__, 3) . '/';
        return str_starts_with($file, $plugin) ? substr($file, strlen($plugin)) : basename($file);
    }

    /** For tests: forget the request so the next one starts with a fresh budget. */
    public static function reset(): void
    {
        self::$requestId = null;
        self::$written = 0;
        self::$pruned = false;
    }
}
