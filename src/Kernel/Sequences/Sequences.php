<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Sequences;

interface Sequences
{
    /** Allocate from the current account's sequence inside its UnitOfWork callback. */
    public function next(string $name, string|int $period): int;
}
