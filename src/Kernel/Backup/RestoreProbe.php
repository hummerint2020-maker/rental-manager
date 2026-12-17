<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Backup;

/**
 * One module's check that its records came back whole after a restore (docs/OPERATIONS.md). The verifier resolves
 * the probe in a system scope for one account at a time, so a probe reads only that account's rows. It must not
 * write anything, and a problem line names records by public id only, never by a secret or a file path.
 */
interface RestoreProbe
{
    public function check(): RestoreFinding;
}
