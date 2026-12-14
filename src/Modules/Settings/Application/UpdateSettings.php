<?php

declare(strict_types=1);

namespace RentalManager\Modules\Settings\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Settings\Domain\AccountSettings;

/** PUT /settings: replaces every setting at once, audits what changed (PLAN T3.1). */
final class UpdateSettings
{
    public function __construct(
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly SettingsStore $settings,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param array{timezone: string, currency: string, locale: string, receipt_prefix: string,
     *     display_name: ?string, rounding_mode: string, rounding_unit: int, default_grace_days: int} $values
     * @return array<string, int|string|null>
     */
    public function __invoke(array $values): array
    {
        $next = new AccountSettings(
            $values['timezone'],
            strtoupper($values['currency']),
            $values['locale'],
            strtoupper($values['receipt_prefix']),
            $values['display_name'],
            $values['rounding_mode'],
            $values['rounding_unit'],
            $values['default_grace_days']
        );
        $errors = $next->errors();
        if ($errors !== []) {
            throw ValidationFailed::fields($errors);
        }
        $this->work->run(function () use ($next): void {
            $found = $this->settings->find(true);
            if ($found === null) {
                throw new NotFound('not_found', 'The account has no settings row.');
            }
            [$id, $current] = $found;
            if ($current->toArray() === $next->toArray()) {
                return;
            }
            $this->settings->save($id, $next, $this->clock->now());
            $this->audit->record('settings.updated', 'account_settings', $id, $current->toArray(), $next->toArray());
        });
        return $next->toArray();
    }
}
