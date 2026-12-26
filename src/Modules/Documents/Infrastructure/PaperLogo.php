<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Infrastructure;

use GdImage;
use Imagick;
use RentalManager\Kernel\Errors\StorageException;
use RentalManager\Kernel\Paper\AccountLogos;
use RentalManager\Kernel\Paper\LogoPicture;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Modules\Documents\Application\ManageAccountLogo;
use Throwable;

/**
 * Paper\AccountLogos, backed by ManageAccountLogo.
 * Scales a logo down for paper with GD, or Imagick where GD is missing. It is flattened on white because the PDF
 * engine is slow and hungry with transparent pictures, and a phone photo would not fit a request's memory.
 */
final class PaperLogo implements AccountLogos
{
    private const MAX_WIDTH = 480;
    private const MAX_HEIGHT = 240;

    public function __construct(
        private readonly ManageAccountLogo $logos,
        private readonly StorageInterface $storage
    ) {
    }

    public function current(): ?string
    {
        return $this->logos->current();
    }

    public function picture(?string $id): ?LogoPicture
    {
        $logo = $id === null ? null : $this->logos->find($id);
        if ($logo === null) {
            return null;
        }
        try {
            $stream = $this->storage->open($logo->storageKey);
        } catch (StorageException) {
            return null;
        }
        $bytes = stream_get_contents($stream);
        fclose($stream);
        return is_string($bytes) ? self::render($bytes) : null;
    }

    private static function render(string $bytes): ?LogoPicture
    {
        try {
            wp_raise_memory_limit('image');
            return function_exists('imagecreatefromstring') && function_exists('imagepng')
                ? self::withGd($bytes)
                : self::withImagick($bytes);
        } catch (Throwable) {
            return null;
        }
    }

    private static function withGd(string $bytes): ?LogoPicture
    {
        $image = @imagecreatefromstring($bytes);
        if (!$image instanceof GdImage) {
            return null;
        }
        [$width, $height] = self::fit(imagesx($image), imagesy($image));
        $paper = imagecreatetruecolor($width, $height);
        if (!$paper instanceof GdImage) {
            return null;
        }
        imagefill($paper, 0, 0, (int) imagecolorallocate($paper, 255, 255, 255));
        imagecopyresampled($paper, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        ob_start();
        imagepng($paper);
        return self::inline((string) ob_get_clean(), $width, $height);
    }

    private static function withImagick(string $bytes): ?LogoPicture
    {
        if (!class_exists(Imagick::class)) {
            return null;
        }
        $image = new Imagick();
        $image->readImageBlob($bytes);
        [$width, $height] = self::fit($image->getImageWidth(), $image->getImageHeight());
        $image->thumbnailImage($width, $height);
        $image->setImageBackgroundColor('white');
        $image->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
        $image->setImageFormat('png');
        return self::inline($image->getImageBlob(), $width, $height);
    }

    /** @return array{int, int} never larger than the picture itself */
    private static function fit(int $width, int $height): array
    {
        $scale = min(1, self::MAX_WIDTH / max(1, $width), self::MAX_HEIGHT / max(1, $height));
        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }

    private static function inline(string $png, int $width, int $height): ?LogoPicture
    {
        return $png === '' ? null
            : new LogoPicture('data:image/png;base64,' . base64_encode($png), $width, $height);
    }
}
