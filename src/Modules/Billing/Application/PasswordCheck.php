<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/** Asks the signed-in person for their password again before a step that cannot be undone (PLAN T5.5). */
interface PasswordCheck
{
    public function matches(int $userId, string $password): bool;
}
