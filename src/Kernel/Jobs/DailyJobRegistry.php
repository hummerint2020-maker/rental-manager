<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

use InvalidArgumentException;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Outbox\OutboxCleanup;

/** The daily jobs modules declare as `jobs: [['key' => 'billing.late_fees', 'service' => LateFees::class]]`. */
final class DailyJobRegistry
{
    /** @var array<string, string> key => service id */
    private array $jobs = ['kernel.outbox_cleanup' => OutboxCleanup::class];

    /** @param array<string, ModuleDefinition> $modules */
    public function __construct(array $modules)
    {
        foreach ($modules as $module) {
            foreach ($module->jobs as $binding) {
                if (
                    !is_array($binding) || !isset($binding['key'], $binding['service'])
                    || !is_string($binding['key']) || !preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $binding['key'])
                    || !is_string($binding['service']) || $binding['service'] === ''
                ) {
                    throw new InvalidArgumentException('Invalid job in module ' . $module->name);
                }
                if (isset($this->jobs[$binding['key']])) {
                    throw new InvalidArgumentException('Duplicate job key: ' . $binding['key']);
                }
                $this->jobs[$binding['key']] = $binding['service'];
            }
        }
    }

    /** @return array<string, string> key => service id, in declaration order */
    public function all(): array
    {
        return $this->jobs;
    }
}
