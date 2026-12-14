<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Application;

use RentalManager\Kernel\Errors\NotFound;

final class GetSettings
{
    public function __construct(private readonly SettingsStore $settings)
    {
    }

    /** @return array<string, int|string|null> */
    public function __invoke(): array
    {
        $found = $this->settings->find();
        if ($found === null) {
            throw new NotFound('not_found', 'The account has no settings row.');
        }
        return $found[1]->toArray();
    }
}
