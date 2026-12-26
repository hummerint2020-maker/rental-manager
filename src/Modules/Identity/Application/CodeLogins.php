<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: finds the user behind an email or mobile login, and signs in or sets a password for who holds a code. */
interface CodeLogins
{
    /** @return array{user_id: int, email: string|null}|null */
    public function find(string $type, string $value): ?array;

    /** Starts a session for the user, as a password sign-in would. */
    public function signIn(int $userId, bool $remember): void;

    /** Sets the user's password and ends every session they have, on every device. */
    public function changePassword(int $userId, string $password): void;
}
