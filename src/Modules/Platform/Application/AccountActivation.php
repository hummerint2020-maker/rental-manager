<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Application;

/** Marks the current account active; part of the unit of work that initializes it. */
interface AccountActivation
{
    public function activate(): void;
}
