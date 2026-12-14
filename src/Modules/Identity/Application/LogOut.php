<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

final class LogOut
{
    public function __construct(private readonly Authenticator $authenticator)
    {
    }

    public function __invoke(): void
    {
        $this->authenticator->signOut();
    }
}
