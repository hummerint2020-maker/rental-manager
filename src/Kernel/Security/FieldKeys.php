<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Security;

use RuntimeException;

/**
 * Where field encryption keys come from (HOSTING.md). `RM_ENCRYPTION_KEY` in wp-config.php (32 random bytes,
 * base64) is preferred because it keeps the key out of the database. Without it, a random key is created once and
 * kept in the non-autoloaded option `rm_field_key`, so a site works out of the box; that key keeps opening older
 * values after the constant is added later.
 */
final class FieldKeys
{
    public const CONSTANT = 'RM_ENCRYPTION_KEY';
    public const OPTION = 'rm_field_key';

    public static function cipher(): FieldCipher
    {
        $keys = [];
        if (defined(self::CONSTANT)) {
            $configured = self::decode((string) constant(self::CONSTANT));
            if ($configured === null) {
                throw new RuntimeException('RM_ENCRYPTION_KEY must be 32 random bytes, base64-encoded.');
            }
            $keys[] = $configured;
        }
        $stored = self::stored($keys === []);
        if ($stored !== null) {
            $keys[] = $stored;
        }
        if ($keys === []) {
            throw new RuntimeException('No field encryption key is available.');
        }
        return new SodiumFieldCipher($keys);
    }

    /**
     * Where keys are configured, without creating one: 'constant' for RM_ENCRYPTION_KEY, 'option' for the stored key.
     *
     * @return list<string>
     */
    public static function sources(): array
    {
        $sources = defined(self::CONSTANT) ? ['constant'] : [];
        if (get_option(self::OPTION, null) !== null) {
            $sources[] = 'option';
        }
        return $sources;
    }

    public static function decode(string $value): ?string
    {
        $value = trim($value);
        if (str_starts_with($value, 'base64:')) {
            $value = substr($value, 7);
        }
        $key = base64_decode($value, true);
        return is_string($key) && strlen($key) === SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES ? $key : null;
    }

    private static function stored(bool $create): ?string
    {
        $value = get_option(self::OPTION, null);
        if ($value === null && $create) {
            // add_option() is a no-op when another request created the key first; read whichever won.
            $key = base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));
            add_option(self::OPTION, $key, '', false);
            $value = get_option(self::OPTION, null);
        }
        if ($value === null) {
            return null;
        }
        $key = is_string($value) ? self::decode($value) : null;
        if ($key === null) {
            throw new RuntimeException('The stored field encryption key is damaged.');
        }
        return $key;
    }
}
