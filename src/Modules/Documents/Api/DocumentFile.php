<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Api;

/** An open stored file, ready to send. The caller closes `stream` (FileResponse does). */
final class DocumentFile
{
    /** @param resource $stream */
    public function __construct(
        public readonly string $id,
        public readonly mixed $stream,
        public readonly int $size,
        public readonly string $mime,
        public readonly string $filename
    ) {
    }
}
