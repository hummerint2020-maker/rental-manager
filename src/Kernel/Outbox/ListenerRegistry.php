<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use InvalidArgumentException;
use RentalManager\Kernel\Container\ModuleDefinition;

final class ListenerRegistry
{
    /** @var array<string, list<string>> */
    private array $listeners = [];

    /** @param array<string, ModuleDefinition> $modules */
    public function __construct(array $modules)
    {
        foreach ($modules as $module) {
            foreach ($module->listeners as $binding) {
                if (
                    !is_array($binding) || !isset($binding['event'], $binding['service'])
                    || !is_string($binding['event']) || !preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $binding['event'])
                    || !is_string($binding['service']) || $binding['service'] === ''
                ) {
                    throw new InvalidArgumentException('Invalid listener in module ' . $module->name);
                }
                $name = $binding['event'];
                $service = $binding['service'];
                if (in_array($service, $this->listeners[$name] ?? [], true)) {
                    throw new InvalidArgumentException('Duplicate listener for ' . $name . ': ' . $service);
                }
                $this->listeners[$name][] = $service;
            }
        }
    }

    /** @return list<string> */
    public function forEvent(string $name): array
    {
        return $this->listeners[$name] ?? [];
    }
}
