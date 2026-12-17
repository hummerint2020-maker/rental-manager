<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Health;

/**
 * Sends PHP warnings, notices, deprecations and fatal errors raised in the plugin's own files to ErrorLog
 * (PLAN T11.4). Errors from WordPress core or other plugins are left alone, errors silenced with @ are skipped,
 * and PHP's own handling (and any earlier handler) still runs afterwards.
 */
final class PhpErrorCapture
{
    private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;
    private static bool $registered = false;
    /** @var null|callable(int, string, string, int): bool */
    private static $previous = null;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        self::$previous = set_error_handler([self::class, 'handle']);
        register_shutdown_function([self::class, 'shutdown']);
    }

    public static function handle(int $level, string $message, string $file = '', int $line = 0): bool
    {
        if ((error_reporting() & $level) !== 0 && self::ours($file)) {
            ErrorLog::record([
                'source' => 'php', 'level' => self::level($level), 'error_class' => self::name($level),
                'message' => $message, 'file' => $file, 'line' => $line,
            ]);
        }
        return self::$previous !== null ? (bool) (self::$previous)($level, $message, $file, $line) : false;
    }

    public static function shutdown(): void
    {
        $error = error_get_last();
        if ($error !== null && ($error['type'] & self::FATAL) !== 0 && self::ours($error['file'])) {
            ErrorLog::record([
                'source' => 'php', 'level' => 'fatal', 'error_class' => self::name($error['type']),
                'message' => $error['message'], 'file' => $error['file'], 'line' => $error['line'],
            ]);
        }
    }

    public static function ours(string $file): bool
    {
        return $file !== '' && str_starts_with($file, dirname(__DIR__, 3) . '/');
    }

    private static function level(int $level): string
    {
        return match (true) {
            ($level & (E_WARNING | E_USER_WARNING | E_CORE_WARNING | E_COMPILE_WARNING)) !== 0 => 'warning',
            ($level & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0 => 'deprecated',
            ($level & (E_NOTICE | E_USER_NOTICE)) !== 0 => 'notice',
            default => 'error',
        };
    }

    private static function name(int $level): string
    {
        $names = [
            E_ERROR => 'E_ERROR', E_WARNING => 'E_WARNING', E_PARSE => 'E_PARSE', E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR', E_CORE_WARNING => 'E_CORE_WARNING', E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING', E_USER_ERROR => 'E_USER_ERROR',
            E_USER_WARNING => 'E_USER_WARNING', E_USER_NOTICE => 'E_USER_NOTICE',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED', E_USER_DEPRECATED => 'E_USER_DEPRECATED',
        ];
        return $names[$level] ?? 'E_' . $level;
    }
}
