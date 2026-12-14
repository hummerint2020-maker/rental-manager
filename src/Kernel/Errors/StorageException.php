<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Errors;

use RuntimeException;

/** A stored file is missing, its key is malformed, or the disk refused a write. Never shown to users as is. */
final class StorageException extends RuntimeException
{
}
