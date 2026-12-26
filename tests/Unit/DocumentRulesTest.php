<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Http\FileResponse;
use RentalManager\Modules\Documents\Domain\DisplayName;
use RentalManager\Modules\Documents\Domain\DocumentType;
use RentalManager\Modules\Documents\Domain\FileFormat;
use RentalManager\Modules\Documents\Infrastructure\ExifOrientation;
use RentalManager\Tests\Support\Files\SampleFiles;

final class DocumentRulesTest extends TestCase
{
    public function testDisplayNamesKeepOnlyTheBaseNameWithoutItsExtension(): void
    {
        $cases = [
            '../../etc/passwd' => 'passwd',
            'C:\\Users\\a\\عقد الإيجار.PDF' => 'عقد الإيجار',
            "a\x00b\nc.php.jpg" => 'a b c.php',
            '.htaccess' => 'htaccess',
            'x<y>:z?.png' => 'x_y_z_',
            '   ' => 'document',
            "\xC3\x28.jpg" => 'document',
        ];
        foreach ($cases as $input => $expected) {
            self::assertSame($expected, DisplayName::clean($input), $input);
        }
        self::assertSame(DisplayName::MAX, mb_strlen(DisplayName::clean(str_repeat('ب', 400) . '.pdf')));
        self::assertSame('عقد.webp', DisplayName::download('عقد', FileFormat::Webp));
    }

    public function testTypesNameWhatTheyAcceptAndWhichAreSensitive(): void
    {
        self::assertNotContains('receipt_pdf', DocumentType::uploadable());
        self::assertSame(['renter_id', 'payment_proof'], array_values(array_map(
            static fn (DocumentType $type): string => $type->value,
            array_filter(DocumentType::cases(), static fn (DocumentType $type): bool => $type->sensitive())
        )));
        self::assertFalse(DocumentType::UnitImage->accepts(FileFormat::Pdf));
        self::assertTrue(DocumentType::UnitImage->accepts(FileFormat::Png));
        self::assertTrue(DocumentType::Contract->accepts(FileFormat::Pdf));
        self::assertTrue(DocumentType::Contract->accepts(FileFormat::Jpeg));
        self::assertFalse(DocumentType::ReceiptPdf->accepts(FileFormat::Jpeg));
        self::assertFalse(DocumentType::AccountLogo->accepts(FileFormat::Pdf));
        self::assertTrue(DocumentType::AccountLogo->accepts(FileFormat::Webp));
        self::assertContains('account_logo', DocumentType::uploadable());
        self::assertNull(FileFormat::fromMime('image/gif'));
        self::assertSame(20 * 1024 * 1024, FileFormat::largestBytes());
    }

    public function testExifOrientationIsReadFromTheJpegItself(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'rm-exif');
        try {
            file_put_contents($path, SampleFiles::jpegWithGps(10, 10, 6));
            self::assertSame(6, ExifOrientation::read($path));
            file_put_contents($path, SampleFiles::png());
            self::assertSame(1, ExifOrientation::read($path));
            file_put_contents($path, "\xFF\xD8\xFF\xE1\x00\x02");
            self::assertSame(1, ExifOrientation::read($path));
        } finally {
            @unlink($path);
        }
    }

    public function testDownloadsGiveOldClientsAnAsciiNameAndEveryoneTheRealOne(): void
    {
        $stream = fopen('php://memory', 'r');
        self::assertIsResource($stream);
        $headers = (new FileResponse($stream, 3, 'application/pdf', 'عقد 2026 "final".pdf'))->headers();
        fclose($stream);
        self::assertSame(
            'attachment; filename="2026_final.pdf"; filename*=UTF-8\'\'' . rawurlencode('عقد 2026 "final".pdf'),
            $headers['Content-Disposition']
        );
        self::assertSame("default-src 'none'; sandbox", $headers['Content-Security-Policy']);
    }
}
