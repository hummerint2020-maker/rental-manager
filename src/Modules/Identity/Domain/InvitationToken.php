<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

/** Invitation tokens: 256 random bits shown once as base64url; only their SHA-256 is stored (DOMAIN §4). */
final class InvitationToken
{
    public const TTL_DAYS = 7;

    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function isWellFormed(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) === 1;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
