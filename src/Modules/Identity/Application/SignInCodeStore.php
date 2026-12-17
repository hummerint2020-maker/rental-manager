<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use DateTimeImmutable;
use RentalManager\Modules\Identity\Domain\SignInCode;

/** Port: rm_sign_in_codes, one current code per user. */
interface SignInCodeStore
{
    /** A keyed hash of the user's code, so a copy of the table does not give the codes away. */
    public function hash(int $userId, string $code): string;

    /** Stores a fresh code for the user, replacing any earlier one. */
    public function replace(int $userId, string $hash, DateTimeImmutable $expiresAt, DateTimeImmutable $now): void;

    public function current(int $userId): ?SignInCode;

    /** Counts one wrong try. */
    public function failed(int $id): void;

    /** Marks the code used; false when another request used it first. */
    public function consume(int $id, DateTimeImmutable $now): bool;
}
