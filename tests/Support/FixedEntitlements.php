<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support;

use RentalManager\Kernel\Entitlements\Entitlements;

/** Entitlements with fixed values, for tests that build services by hand. Unknown keys are 0. */
final class FixedEntitlements implements Entitlements
{
    /** @param array<string, int> $values */
    public function __construct(private readonly array $values)
    {
    }

    public function limit(string $key): int
    {
        return $this->values[$key] ?? 0;
    }

    public function enabled(string $key): bool
    {
        return ($this->values[$key] ?? 0) > 0;
    }
}
