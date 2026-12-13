<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Domain;

/**
 * Login identifiers (DOMAIN §4): an email address or a mobile number in E.164 form.
 * Egyptian local numbers (01xxxxxxxxx) are stored as +201xxxxxxxxx.
 */
final class LoginIdentifier
{
    public const EMAIL = 'email';
    public const MOBILE = 'mobile';

    public static function email(string $raw): ?string
    {
        $email = strtolower(trim($raw));
        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return $email;
    }

    public static function mobile(string $raw): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', trim($raw));
        if (!is_string($digits) || $digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = '+' . substr($digits, 2);
        } elseif (preg_match('/^01[0-25]\d{8}$/D', $digits) === 1) {
            $digits = '+2' . $digits;
        }
        return preg_match('/^\+[1-9]\d{7,14}$/D', $digits) === 1 ? $digits : null;
    }

    /** @return array{0: string, 1: string}|null [type, value] for whatever a login form received */
    public static function parse(string $raw): ?array
    {
        if (str_contains($raw, '@')) {
            $email = self::email($raw);
            return $email === null ? null : [self::EMAIL, $email];
        }
        $mobile = self::mobile($raw);
        return $mobile === null ? null : [self::MOBILE, $mobile];
    }
}
