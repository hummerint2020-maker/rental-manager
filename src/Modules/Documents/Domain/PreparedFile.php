<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Domain;

/** A checked, cleaned copy of an upload, ready to store. `path` is a temporary file the caller removes. */
final class PreparedFile
{
    public function __construct(
        public readonly string $path,
        public readonly FileFormat $format,
        public readonly int $sizeBytes,
        public readonly string $checksum
    ) {
    }
}
