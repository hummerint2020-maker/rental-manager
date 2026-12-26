<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

/** Port: delivers the emails of sign-in without a password through the site's mail setup. */
interface SignInCodeSender
{
    /** @param bool $forPassword the code was asked for to choose a new password, so the email says so */
    public function email(string $to, string $code, string $locale, bool $forPassword = false): void;

    /** Tells the login's owner that its password was changed, in case it was not them. */
    public function passwordChanged(string $to, string $locale): void;
}
