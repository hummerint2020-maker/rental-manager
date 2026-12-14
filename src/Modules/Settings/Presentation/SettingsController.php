<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Settings\Application\GetSettings;
use RentalManager\Modules\Settings\Application\UpdateSettings;

/** GET and PUT /settings (owner, account.settings.manage). */
final class SettingsController extends BaseController
{
    public function __construct(private readonly GetSettings $get, private readonly UpdateSettings $update)
    {
    }

    public function show(Request $request): Response
    {
        return $this->ok(($this->get)());
    }

    public function update(Request $request): Response
    {
        $input = $this->input($request->body())->only(
            'timezone',
            'currency',
            'locale',
            'receipt_prefix',
            'display_name',
            'rounding_mode',
            'rounding_unit',
            'default_grace_days'
        );
        $timezone = $input->string('timezone', true, 64);
        $currency = $input->string('currency', true, 3);
        $locale = $input->string('locale', true, 10);
        $prefix = $input->string('receipt_prefix', true, 20);
        $displayName = $input->string('display_name', false, 190);
        $mode = $input->string('rounding_mode', true, 16);
        $unit = $input->int('rounding_unit', true, 1, 1_000_000);
        $grace = $input->int('default_grace_days', true, 0, 365);
        $input->validate();
        return $this->ok(($this->update)([
            'timezone' => (string) $timezone,
            'currency' => (string) $currency,
            'locale' => (string) $locale,
            'receipt_prefix' => (string) $prefix,
            'display_name' => $displayName,
            'rounding_mode' => (string) $mode,
            'rounding_unit' => (int) $unit,
            'default_grace_days' => (int) $grace,
        ]));
    }
}
