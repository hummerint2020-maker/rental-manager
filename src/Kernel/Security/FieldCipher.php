<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Security;

/**
 * Encrypts single sensitive fields (a renter's national id) for storage. The context names the field and its
 * account, so a sealed value copied to another field or account no longer opens.
 */
interface FieldCipher
{
    public function encrypt(string $plain, string $context): string;

    /** @throws \RuntimeException when the value was not sealed by a known key for this context */
    public function decrypt(string $sealed, string $context): string;
}
