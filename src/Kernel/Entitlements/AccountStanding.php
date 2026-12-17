<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Entitlements;

/**
 * An account's access mode from its admin status and subscription (DOMAIN §3), with the banner the app shows and
 * the platform admin's message for it. The Platform module provides it.
 */
interface AccountStanding
{
    public const FULL = 'full';
    public const READ_ONLY = 'read_only';
    public const BLOCKED = 'blocked';

    /**
     * @return array{mode: string, banner: ?array{kind: string, ends_at: ?string, message: string}, message: string}
     *         `ends_at` is UTC `Y-m-d H:i:s`; `message` is the platform admin's text for this state ('' when unset)
     */
    public function of(int $accountId): array;
}
