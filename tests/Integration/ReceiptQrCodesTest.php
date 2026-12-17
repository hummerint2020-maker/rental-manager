<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RentalManager\Modules\Billing\Infrastructure\MpdfQrCodes;
use RentalManager\Vendor\Mpdf\QrCode\QrCode;

/** The receipt QR code (PLAN T12.5): the SVG draws exactly the modules the encoder made for the link. */
final class ReceiptQrCodesTest extends TestCase
{
    public function testTheSvgDrawsTheEncodersModulesForTheLinkWithItsQuietZone(): void
    {
        $link = 'https://example.test/app/verify/AbCdEfGhIjKlMnOpQrStUv';
        $svg = (new MpdfQrCodes())->svg($link);

        $code = new QrCode($link, 'M');
        $size = $code->getQrSize();
        $final = $code->getFinal();
        $expected = [];
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $expected[$y][$x] = !empty($final[$x + $y * $size + 1]);
            }
        }

        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg"', $svg);
        self::assertStringContainsString('viewBox="0 0 ' . $size . ' ' . $size . '"', $svg);
        self::assertSame(1, preg_match('#<g fill="\#000000">(.*)</g>#', $svg, $group));
        preg_match_all('#<rect x="(\d+)" y="(\d+)" width="(\d+)" height="1"/>#', $group[1], $runs, PREG_SET_ORDER);
        self::assertNotEmpty($runs);
        $drawn = array_fill(0, $size, array_fill(0, $size, false));
        foreach ($runs as [, $x, $y, $width]) {
            for ($i = 0; $i < (int) $width; $i++) {
                self::assertFalse($drawn[(int) $y][(int) $x + $i], 'No module is drawn twice.');
                $drawn[(int) $y][(int) $x + $i] = true;
            }
        }
        self::assertSame($expected, $drawn);

        // Version 4 at level M: 33 modules plus a quiet zone of 4 on each side, all light.
        self::assertSame(41, $size);
        foreach ([0, 1, 2, 3, $size - 4, $size - 3, $size - 2, $size - 1] as $edge) {
            self::assertNotContains(true, $drawn[$edge]);
            self::assertNotContains(true, array_column($drawn, $edge));
        }
        // The three finder patterns sit in their corners.
        foreach ([[4, 4], [$size - 11, 4], [4, $size - 11]] as [$left, $top]) {
            self::assertSame(array_fill(0, 7, true), array_slice($drawn[$top], $left, 7));
            self::assertSame([true, false, false, false, false, false, true], array_slice($drawn[$top + 1], $left, 7));
        }
    }

    public function testALongerLinkGetsALargerCodeAndTheSameLinkTheSameCode(): void
    {
        $qr = new MpdfQrCodes();
        $short = $qr->svg('https://example.test/app/verify/AbCdEfGhIjKlMnOpQrStUv');
        self::assertSame($short, $qr->svg('https://example.test/app/verify/AbCdEfGhIjKlMnOpQrStUv'));
        $long = $qr->svg('https://a-much-longer-host-name.example.test/sub/folder/app/verify/AbCdEfGhIjKlMnOpQrStUv');
        self::assertSame(1, preg_match('#width="(\d+)"#', $long, $match));
        self::assertGreaterThan(41, (int) $match[1]);
        self::assertNotNull($qr->svg(str_repeat('a', MpdfQrCodes::MAX_BYTES)), 'Version 10-M holds 213 bytes.');
        self::assertNull($qr->svg(str_repeat('a', MpdfQrCodes::MAX_BYTES + 1)), 'Longer text gets no code.');
    }

    public function testEveryVersionUpToTheLongestLinkUsesOnlyThePackagedTables(): void
    {
        // bin/package.sh keeps the level M tables of versions 1 to 10; these lengths fill each version exactly.
        $capacities = [1 => 14, 26, 42, 62, 84, 106, 122, 152, 180, MpdfQrCodes::MAX_BYTES];
        $ecc = new \ReflectionProperty(QrCode::class, 'rsEccCodewords');
        foreach ($capacities as $version => $bytes) {
            $code = new QrCode(str_repeat('a', $bytes), 'M');
            self::assertSame(17 + 4 * $version + 8, $code->getQrSize(), 'Version ' . $version);
            self::assertContains($ecc->getValue($code), [10, 16, 18, 22, 24, 26], 'Version ' . $version);
        }
    }
}
