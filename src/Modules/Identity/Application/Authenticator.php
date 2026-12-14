<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: WordPress sign-in with the plugin's mobile/email identifier mapping. */
interface Authenticator
{
    /** Returns the user id, or null for any failure, so callers cannot tell which part was wrong. */
    public function signIn(string $login, string $password, bool $remember): ?int;

    /** A REST nonce for the user who is now signed in. */
    public function restNonce(): string;

    /** Ends the current session (this browser only). */
    public function signOut(): void;
}
