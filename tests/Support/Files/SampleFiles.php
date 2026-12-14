<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Files;

use RuntimeException;

/** Small files built at test time, so the repository carries no binary fixtures. */
final class SampleFiles
{
    public const SECRET = 'SECRET-GPS-30.0444N';

    /** A JPEG with an EXIF block holding an orientation, a description and a GPS directory. */
    public static function jpegWithGps(int $width = 40, int $height = 20, int $orientation = 6): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new RuntimeException('GD is required for the document tests.');
        }
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagejpeg($image, null, 90);
        $jpeg = (string) ob_get_clean();
        $exif = self::exif($orientation);
        $app1 = "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif;
        return substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);
    }

    public static function png(int $width = 10, int $height = 10): string
    {
        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new RuntimeException('GD is required for the document tests.');
        }
        ob_start();
        imagepng($image);
        return (string) ob_get_clean();
    }

    /** A PNG header that claims a picture larger than the 6000 px limit; nothing is ever decoded. */
    public static function hugePng(): string
    {
        $ihdr = 'IHDR' . pack('NN', 9000, 10) . "\x08\x02\x00\x00\x00";
        return "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr))
            . pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
    }

    public static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            . "2 0 obj << /Type /Pages /Kids [] /Count 0 >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    }

    private static function exif(int $orientation): string
    {
        // Little-endian TIFF: IFD0 at 8 with Orientation, ImageDescription and the GPS pointer; GPS IFD after it.
        $description = self::SECRET . "\0";
        $ifd0 = 8;
        $ifd0Size = 2 + 3 * 12 + 4;
        $gps = $ifd0 + $ifd0Size;
        $gpsSize = 2 + 1 * 12 + 4;
        $text = $gps + $gpsSize;
        $tiff = "II*\0" . pack('V', $ifd0);
        $tiff .= pack('v', 3)
            . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            . pack('vvVV', 0x010E, 2, strlen($description), $text)
            . pack('vvVV', 0x8825, 4, 1, $gps)
            . pack('V', 0);
        $tiff .= pack('v', 1) . pack('vvVa4', 0x0001, 2, 2, "N\0\0\0") . pack('V', 0);
        $tiff .= $description;
        return "Exif\0\0" . $tiff;
    }
}
