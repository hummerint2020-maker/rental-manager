<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: delivers a sign-in code by email through the site's mail setup. */
interface SignInCodeSender
{
    public function email(string $to, string $code, string $locale): void;
}
