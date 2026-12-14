<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Modules\Documents\Domain\PreparedFile;

/**
 * Decides what an upload really is from its bytes and makes the copy that gets stored: images are decoded and
 * written again, which drops EXIF (GPS included) and anything hidden after the image data; PDFs are checked and
 * kept as they are.
 */
interface FileSanitizer
{
    /** @throws DomainRuleException unsupported_file, image_too_large or file_too_large */
    public function prepare(string $path): PreparedFile;

    /** Removes the prepared copy once it is stored or refused. */
    public function discard(PreparedFile $file): void;
}
