<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Backup;

use InvalidArgumentException;
use RentalManager\Kernel\Container\ModuleDefinition;

/** The restore probes modules declare as `restoreProbes: [['key' => 'documents.files', 'service' => …]]`. */
final class RestoreProbeRegistry
{
    /** @var array<string, string> key => service id */
    private array $probes = [];

    /** @param array<string, ModuleDefinition> $modules */
    public function __construct(array $modules)
    {
        foreach ($modules as $module) {
            foreach ($module->restoreProbes as $binding) {
                if (
                    !is_array($binding) || !isset($binding['key'], $binding['service'])
                    || !is_string($binding['key']) || !preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $binding['key'])
                    || !is_string($binding['service']) || $binding['service'] === ''
                ) {
                    throw new InvalidArgumentException('Invalid restore probe in module ' . $module->name);
                }
                if (isset($this->probes[$binding['key']])) {
                    throw new InvalidArgumentException('Duplicate restore probe key: ' . $binding['key']);
                }
                $this->probes[$binding['key']] = $binding['service'];
            }
        }
    }

    /** @return array<string, string> key => service id, in declaration order */
    public function all(): array
    {
        return $this->probes;
    }
}
