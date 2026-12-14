<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

/** Port: the display name of the user who approved or recorded money, as receipts print it. */
interface StaffNames
{
    public function name(int $userId): ?string;
}
