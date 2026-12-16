<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

/**
 * Platform-wide settings kept by the System Admin (DOMAIN §3): grace days after a paid period ends, and the
 * messages shown with each access banner. Stored in one WordPress option; missing or broken values fall back to
 * the defaults in docs/QUESTIONS.md (T9.2).
 */
final class PlatformSettings
{
    public const OPTION = 'rm_platform_settings';
    public const DEFAULT_GRACE_DAYS = 7;
    public const MAX_GRACE_DAYS = 90;
    public const MESSAGES = ['trial', 'past_due', 'read_only', 'blocked'];
    public const MAX_MESSAGE = 500;

    /** @return array{grace_days: int, messages: array<string, string>} */
    public function all(): array
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? $stored : [];
        $grace = $stored['grace_days'] ?? self::DEFAULT_GRACE_DAYS;
        $messages = [];
        foreach (self::MESSAGES as $kind) {
            $text = $stored['messages'][$kind] ?? '';
            $messages[$kind] = is_string($text) ? $text : '';
        }
        return [
            'grace_days' => is_int($grace) ? max(0, min(self::MAX_GRACE_DAYS, $grace)) : self::DEFAULT_GRACE_DAYS,
            'messages' => $messages,
        ];
    }

    /** @param array<string, string> $messages */
    public function save(int $graceDays, array $messages): void
    {
        $clean = [];
        foreach (self::MESSAGES as $kind) {
            $clean[$kind] = mb_substr(trim($messages[$kind] ?? ''), 0, self::MAX_MESSAGE);
        }
        update_option(self::OPTION, [
            'grace_days' => max(0, min(self::MAX_GRACE_DAYS, $graceDays)),
            'messages' => $clean,
        ], false);
    }
}
