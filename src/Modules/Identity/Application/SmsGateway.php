<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/**
 * Port: text messages for sign-in codes (PLAN T12.4). No provider is chosen yet, so the only implementation says it
 * is unavailable and mobile logins cannot get a code.
 */
interface SmsGateway
{
    public function available(): bool;

    public function send(string $mobile, string $message): void;
}
