<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Infrastructure;

use RentalManager\Modules\Settings\Api\AccountSettingsInitializer;
use RentalManager\Modules\Settings\Api\DocumentIssuer;
use RentalManager\Modules\Settings\Application\SettingsStore;
use RentalManager\Modules\Settings\Domain\AccountSettings;

final class SettingsIssuer implements DocumentIssuer
{
    private ?AccountSettings $settings = null;
    private bool $loaded = false;

    public function __construct(private readonly SettingsStore $store)
    {
    }

    public function receiptPrefix(): string
    {
        return $this->settings()?->receiptPrefix ?? AccountSettingsInitializer::RECEIPT_PREFIX;
    }

    public function displayName(): ?string
    {
        return $this->settings()?->displayName;
    }

    public function locale(): string
    {
        return $this->settings()?->locale ?? AccountSettingsInitializer::LOCALE;
    }

    private function settings(): ?AccountSettings
    {
        if (!$this->loaded) {
            $this->settings = $this->store->find()[1] ?? null;
            $this->loaded = true;
        }
        return $this->settings;
    }
}
