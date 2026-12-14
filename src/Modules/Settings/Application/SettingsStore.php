<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Application;

use DateTimeImmutable;
use RentalManager\Modules\Settings\Domain\AccountSettings;

/** Port: the context account's settings row. */
interface SettingsStore
{
    /** @return array{0: int, 1: AccountSettings}|null row id and settings */
    public function find(bool $forUpdate = false): ?array;

    public function save(int $id, AccountSettings $settings, DateTimeImmutable $now): void;
}
