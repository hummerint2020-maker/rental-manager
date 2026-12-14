<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Security;

use InvalidArgumentException;
use RuntimeException;

/**
 * XChaCha20-Poly1305 (libsodium) with a random nonce per value. A sealed value reads
 * `v1.<key id>.<base64 nonce+ciphertext>`, so values sealed under an older key still open while that key is kept,
 * and a missing key fails loudly instead of returning garbage.
 */
final class SodiumFieldCipher implements FieldCipher
{
    private const VERSION = 'v1';

    /** @var array<string, string> key id => key */
    private readonly array $keys;
    private readonly string $active;

    /** @param non-empty-list<string> $keys 32-byte keys; the first one seals new values */
    public function __construct(array $keys)
    {
        $byId = [];
        foreach ($keys as $key) {
            if (strlen($key) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
                throw new InvalidArgumentException('Field encryption keys are 32 bytes.');
            }
            $byId[self::keyId($key)] ??= $key;
        }
        $this->keys = $byId;
        $this->active = (string) array_key_first($byId);
    }

    public static function keyId(string $key): string
    {
        return substr(hash('sha256', 'rm-field-key|' . $key), 0, 8);
    }

    public function encrypt(string $plain, string $context): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $plain,
            self::additionalData($this->active, $context),
            $nonce,
            $this->keys[$this->active]
        );
        return self::VERSION . '.' . $this->active . '.' . base64_encode($nonce . $cipher);
    }

    public function decrypt(string $sealed, string $context): string
    {
        $parts = explode('.', $sealed, 3);
        if (count($parts) !== 3 || $parts[0] !== self::VERSION) {
            throw new RuntimeException('The sealed value has an unknown format.');
        }
        [, $keyId, $payload] = $parts;
        if (!isset($this->keys[$keyId])) {
            throw new RuntimeException('The key that sealed this value is not configured.');
        }
        $bytes = base64_decode($payload, true);
        $nonceBytes = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($bytes === false || strlen($bytes) <= $nonceBytes) {
            throw new RuntimeException('The sealed value is damaged.');
        }
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($bytes, $nonceBytes),
            self::additionalData($keyId, $context),
            substr($bytes, 0, $nonceBytes),
            $this->keys[$keyId]
        );
        if ($plain === false) {
            throw new RuntimeException('The sealed value does not open with this key and context.');
        }
        return $plain;
    }

    private static function additionalData(string $keyId, string $context): string
    {
        return self::VERSION . '|' . $keyId . '|' . $context;
    }
}
