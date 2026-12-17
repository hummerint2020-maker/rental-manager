<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/**
 * Port: the failed sign-in throttle from T11.1 (per login and per IP), shared by passwords and codes, plus a limit
 * on how often codes are sent to one login.
 */
interface SignInThrottle
{
    /** Seconds until the login or this address may try again, or null when it may try now. */
    public function blocked(string $login): ?int;

    public function failed(string $login): void;

    public function succeeded(string $login): void;

    /** Counts one code sent to the login; throws RateLimited when it has had too many. */
    public function codeSent(string $login): void;
}
