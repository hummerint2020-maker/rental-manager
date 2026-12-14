<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

use finfo;
use GdImage;
use Imagick;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Modules\Documents\Application\FileSanitizer;
use RentalManager\Modules\Documents\Domain\FileFormat;
use RentalManager\Modules\Documents\Domain\PreparedFile;
use RuntimeException;
use Throwable;

/**
 * finfo decides the format from the bytes; the client's name and type are never trusted. Images are checked for
 * size from their header before any decoding, then decoded and saved again with GD (Imagick when GD cannot read
 * the format), turned upright first so dropping EXIF does not turn photos sideways. PDFs must start with `%PDF-`.
 */
final class ImageSanitizer implements FileSanitizer
{
    private const JPEG_QUALITY = 85;
    private const WEBP_QUALITY = 85;

    public function __construct(private readonly string $workspace)
    {
    }

    /** Works in WordPress's temporary folder, the one PHP's own uploads land in. */
    public static function inTemporaryFolder(): self
    {
        return new self(get_temp_dir());
    }

    public function discard(PreparedFile $file): void
    {
        if (str_starts_with(basename($file->path), 'rm-upload-')) {
            @unlink($file->path);
        }
    }

    public function prepare(string $path): PreparedFile
    {
        $size = @filesize($path);
        if (!is_file($path) || $size === false || $size === 0) {
            throw self::unsupported();
        }
        if ($size > FileFormat::largestBytes()) {
            throw new DomainRuleException('file_too_large', 'The file is too large.', [
                'max_bytes' => FileFormat::largestBytes(),
            ]);
        }
        $format = FileFormat::fromMime((string) (new finfo(FILEINFO_MIME_TYPE))->file($path));
        if ($format === null) {
            throw self::unsupported();
        }
        $target = $this->temporary();
        try {
            if ($format === FileFormat::Pdf) {
                $this->pdf($path, $target);
            } else {
                $this->image($path, $format, $target);
            }
            clearstatcache(true, $target);
            $written = (int) filesize($target);
            $check = FileFormat::fromMime((string) (new finfo(FILEINFO_MIME_TYPE))->file($target));
            if ($written === 0 || $check !== $format) {
                throw new RuntimeException('The cleaned file is not what it should be.');
            }
            return new PreparedFile($target, $format, $written, (string) hash_file('sha256', $target));
        } catch (DomainRuleException $refused) {
            @unlink($target);
            throw $refused;
        } catch (Throwable $error) {
            @unlink($target);
            throw self::unsupported($error);
        }
    }

    private function pdf(string $source, string $target): void
    {
        $head = (string) file_get_contents($source, false, null, 0, 5);
        if ($head !== '%PDF-' || !@copy($source, $target)) {
            throw self::unsupported();
        }
    }

    private function image(string $source, FileFormat $format, string $target): void
    {
        $info = @getimagesize($source);
        if (!is_array($info) || $info[0] < 1 || $info[1] < 1) {
            throw self::unsupported();
        }
        if ($info[0] > FileFormat::MAX_PIXELS_SIDE || $info[1] > FileFormat::MAX_PIXELS_SIDE) {
            throw new DomainRuleException('image_too_large', 'The image is too large.', [
                'max_pixels' => FileFormat::MAX_PIXELS_SIDE,
            ]);
        }
        // Decoding a large photo needs more than the usual request memory; WordPress raises it the same way.
        wp_raise_memory_limit('image');
        $orientation = $format === FileFormat::Jpeg ? ExifOrientation::read($source) : 1;
        if (self::gdHandles($format)) {
            $this->withGd($source, $format, $orientation, $target);
            return;
        }
        if (class_exists(Imagick::class)) {
            $this->withImagick($source, $format, $orientation, $target);
            return;
        }
        throw self::unsupported();
    }

    private static function gdHandles(FileFormat $format): bool
    {
        return match ($format) {
            FileFormat::Jpeg => function_exists('imagecreatefromjpeg') && function_exists('imagejpeg'),
            FileFormat::Png => function_exists('imagecreatefrompng') && function_exists('imagepng'),
            FileFormat::Webp => function_exists('imagecreatefromwebp') && function_exists('imagewebp'),
            FileFormat::Pdf => false,
        };
    }

    private function withGd(string $source, FileFormat $format, int $orientation, string $target): void
    {
        $image = match ($format) {
            FileFormat::Jpeg => @imagecreatefromjpeg($source),
            FileFormat::Png => @imagecreatefrompng($source),
            FileFormat::Webp => @imagecreatefromwebp($source),
            FileFormat::Pdf => false,
        };
        if (!$image instanceof GdImage) {
            throw self::unsupported();
        }
        $image = self::upright($image, $orientation);
        if ($format !== FileFormat::Jpeg) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
        $saved = match ($format) {
            FileFormat::Jpeg => imagejpeg($image, $target, self::JPEG_QUALITY),
            FileFormat::Png => imagepng($image, $target, 6),
            FileFormat::Webp => imagewebp($image, $target, self::WEBP_QUALITY),
            FileFormat::Pdf => false,
        };
        if (!$saved) {
            throw new RuntimeException('The image could not be written.');
        }
    }

    private static function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        // GD turns counter-clockwise: 6 needs a quarter turn clockwise, 8 one counter-clockwise.
        $angle = match ($orientation) {
            3 => 180,
            6, 7 => 270,
            5, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated instanceof GdImage) {
                return $rotated;
            }
        }
        return $image;
    }

    private function withImagick(string $source, FileFormat $format, int $orientation, string $target): void
    {
        $image = new Imagick();
        try {
            $image->readImage($source);
            if ($image->getNumberImages() !== 1) {
                throw self::unsupported();
            }
            if ($orientation !== 1) {
                $image->setImageOrientation($orientation);
                if (method_exists($image, 'autoOrient')) {
                    $image->autoOrient();
                }
            }
            $image->stripImage();
            $image->setImageFormat($format->extension() === 'jpg' ? 'jpeg' : $format->extension());
            $image->setImageCompressionQuality(self::JPEG_QUALITY);
            if (!$image->writeImage($target)) {
                throw new RuntimeException('The image could not be written.');
            }
        } finally {
            $image->clear();
        }
    }

    private function temporary(): string
    {
        if (!is_dir($this->workspace) && !@mkdir($this->workspace, 0700, true) && !is_dir($this->workspace)) {
            throw new RuntimeException('No workspace for uploads.');
        }
        return rtrim($this->workspace, '/\\') . '/rm-upload-' . bin2hex(random_bytes(16));
    }

    private static function unsupported(?Throwable $previous = null): DomainRuleException
    {
        return new DomainRuleException(
            'unsupported_file',
            'Only JPG, PNG, WebP images and PDF files are accepted.',
            ['allowed' => array_map(
                static fn (FileFormat $format): string => $format->extension(),
                FileFormat::cases()
            )],
            $previous
        );
    }
}
