<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Security\FieldKeys;
use RentalManager\Kernel\Security\SodiumFieldCipher;
use RuntimeException;

final class FieldCipherTest extends TestCase
{
    public function testSealedValuesOpenOnlyWithTheirKeyAndContext(): void
    {
        $old = random_bytes(32);
        $new = random_bytes(32);
        $before = new SodiumFieldCipher([$old]);
        $sealed = $before->encrypt('29901011234567', 'renters.id_number|account:1');
        self::assertStringStartsWith('v1.' . SodiumFieldCipher::keyId($old) . '.', $sealed);
        self::assertStringNotContainsString('29901011234567', $sealed);
        self::assertNotSame($sealed, $before->encrypt('29901011234567', 'renters.id_number|account:1'));

        // After a new key is configured, old values still open and new ones use the new key.
        $after = new SodiumFieldCipher([$new, $old]);
        self::assertSame('29901011234567', $after->decrypt($sealed, 'renters.id_number|account:1'));
        self::assertStringStartsWith('v1.' . SodiumFieldCipher::keyId($new) . '.', $after->encrypt('x', 'c'));

        foreach (
            [
                [$before, $sealed, 'renters.id_number|account:2'],
                [new SodiumFieldCipher([$new]), $sealed, 'renters.id_number|account:1'],
                [$before, substr($sealed, 0, -2) . 'AA', 'renters.id_number|account:1'],
                [$before, 'v2.' . substr($sealed, 3), 'renters.id_number|account:1'],
                [$before, 'plain', 'renters.id_number|account:1'],
            ] as [$cipher, $value, $context]
        ) {
            try {
                $cipher->decrypt($value, $context);
                self::fail('Opened a value that must stay sealed: ' . $value);
            } catch (RuntimeException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testConfiguredKeysAreThirtyTwoBase64Bytes(): void
    {
        $key = random_bytes(32);
        self::assertSame($key, FieldKeys::decode(base64_encode($key)));
        self::assertSame($key, FieldKeys::decode(' base64:' . base64_encode($key) . "\n"));
        self::assertNull(FieldKeys::decode(base64_encode(random_bytes(16))));
        self::assertNull(FieldKeys::decode('not base64!'));
    }
}
