<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;

/** Sign-in by mobile or email (DOMAIN §4). Every failure is the same 401, so nobody learns which accounts exist. */
final class LogIn
{
    public function __construct(private readonly Authenticator $authenticator)
    {
    }

    /** @return array{user_id: int, nonce: string} */
    public function __invoke(string $identifier, string $password, bool $remember): array
    {
        $parsed = LoginIdentifier::parse($identifier);
        $userId = $parsed === null || $password === ''
            ? null
            : $this->authenticator->signIn($parsed[1], $password, $remember);
        if ($userId === null) {
            throw new Unauthenticated('invalid_credentials', 'Sign-in failed.');
        }
        return ['user_id' => $userId, 'nonce' => $this->authenticator->restNonce()];
    }
}
