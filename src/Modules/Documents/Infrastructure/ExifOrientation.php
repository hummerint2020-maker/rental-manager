<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

/**
 * Reads the EXIF orientation (tag 0x0112) of a JPEG without the exif extension, so a phone photo can be turned
 * upright before its EXIF is thrown away. Anything unreadable counts as already upright (1).
 */
final class ExifOrientation
{
    private const SCAN = 65536;

    public static function read(string $path): int
    {
        $data = (string) @file_get_contents($path, false, null, 0, self::SCAN);
        if (strlen($data) < 4 || substr($data, 0, 2) !== "\xFF\xD8") {
            return 1;
        }
        $offset = 2;
        while ($offset + 4 <= strlen($data)) {
            if ($data[$offset] !== "\xFF") {
                return 1;
            }
            $marker = ord($data[$offset + 1]);
            $length = self::u16($data, $offset + 2, false);
            if ($marker === 0xDA || $length < 2) {
                return 1;
            }
            if ($marker === 0xE1 && substr($data, $offset + 4, 6) === "Exif\0\0") {
                return self::tiff(substr($data, $offset + 10, $length - 8));
            }
            $offset += 2 + $length;
        }
        return 1;
    }

    private static function tiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }
        $little = match (substr($tiff, 0, 2)) {
            'II' => true,
            'MM' => false,
            default => null,
        };
        if ($little === null) {
            return 1;
        }
        $ifd = self::u32($tiff, 4, $little);
        if ($ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $count = self::u16($tiff, $ifd, $little);
        for ($i = 0; $i < $count; ++$i) {
            $entry = $ifd + 2 + 12 * $i;
            if ($entry + 12 > strlen($tiff)) {
                return 1;
            }
            if (self::u16($tiff, $entry, $little) === 0x0112) {
                $value = self::u16($tiff, $entry + 8, $little);
                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }
        return 1;
    }

    private static function u16(string $data, int $at, bool $little): int
    {
        $value = unpack($little ? 'v' : 'n', substr($data, $at, 2));
        return is_array($value) ? (int) $value[1] : 0;
    }

    private static function u32(string $data, int $at, bool $little): int
    {
        $value = unpack($little ? 'V' : 'N', substr($data, $at, 4));
        return is_array($value) ? (int) $value[1] : 0;
    }
}
