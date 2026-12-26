<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Paper;

/** A logo as an inline PNG on white, with its size in pixels. */
final class LogoPicture
{
    public function __construct(
        public readonly string $dataUri,
        public readonly int $width,
        public readonly int $height
    ) {
    }

    /** @return array{uri: string, width: int, height: int} the shape PaperPage takes */
    public function forPaper(): array
    {
        return ['uri' => $this->dataUri, 'width' => $this->width, 'height' => $this->height];
    }
}
