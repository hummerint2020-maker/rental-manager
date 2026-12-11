<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Id;

use OutOfRangeException;
use RentalManager\Kernel\Clock\Clock;

final class Ulid
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function __construct(private readonly Clock $clock)
    {
    }

    public function generate(): string
    {
        $instant = $this->clock->now();
        $seconds = $instant->getTimestamp();
        if ($seconds < 0 || $seconds > 281474976710) {
            throw new OutOfRangeException('ULID time exceeds its unsigned 48-bit range.');
        }
        $milliseconds = $seconds * 1000 + (int) $instant->format('v');
        if ($milliseconds > 0xffffffffffff) {
            throw new OutOfRangeException('ULID time exceeds its unsigned 48-bit range.');
        }
        // Two leading zero bits pad the 128-bit ULID to 26 Crockford base32 digits.
        $bytes = substr(pack('J', $milliseconds), 2) . random_bytes(10);
        $bits = '00';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $id = '';
        foreach (str_split($bits, 5) as $digit) {
            $id .= self::ALPHABET[(int) bindec($digit)];
        }
        return $id;
    }
}
