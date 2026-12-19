<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/**
 * Port: the failed sign-in throttle from T11.1 as sign-in codes use it. Wrong codes are counted per login apart from
 * wrong passwords, so a login locked by passwords can still sign in with a code; the per-IP count is shared. Also a
 * limit on how often codes are sent to one login.
 */
interface SignInThrottle
{
    /** Seconds until the login's codes or this address may try again, or null when it may try now. */
    public function blocked(string $login): ?int;

    public function failed(string $login): void;

    /** Clears the login's code and password counts. */
    public function succeeded(string $login): void;

    /** Counts one code sent to the login; throws RateLimited when it has had too many. */
    public function codeSent(string $login): void;
}
