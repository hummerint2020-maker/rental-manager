<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Domain;

/** The only file formats the plugin keeps (PLAN T3.5), with their size limits (QUESTIONS.md T3.5). */
enum FileFormat: string
{
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Webp = 'image/webp';
    case Pdf = 'application/pdf';

    public const MAX_PIXELS_SIDE = 6000;
    private const MB = 1024 * 1024;

    public static function fromMime(string $mime): ?self
    {
        return self::tryFrom(strtolower(trim($mime)));
    }

    public function isImage(): bool
    {
        return $this !== self::Pdf;
    }

    public function extension(): string
    {
        return match ($this) {
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Webp => 'webp',
            self::Pdf => 'pdf',
        };
    }

    public function maxBytes(): int
    {
        return $this === self::Pdf ? 20 * self::MB : 10 * self::MB;
    }

    /** The largest file any format accepts; anything bigger is refused before it is read. */
    public static function largestBytes(): int
    {
        return 20 * self::MB;
    }
}
