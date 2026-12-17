<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: finds the user behind an email or mobile login, and signs a user in without a password. */
interface CodeLogins
{
    /** @return array{user_id: int, email: string|null}|null */
    public function find(string $type, string $value): ?array;

    /** Starts a session for the user, as a password sign-in would. */
    public function signIn(int $userId, bool $remember): void;
}
