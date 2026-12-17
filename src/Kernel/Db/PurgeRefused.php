<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Db;

use RuntimeException;

/** An account purge that was not started because a precondition failed; nothing was removed. */
final class PurgeRefused extends RuntimeException
{
}
