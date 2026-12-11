<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Container;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Tenancy\AccountContextHolder;

/** Request-local composition infrastructure. Inject dependencies, never this container, into use cases. */
final class Container
{
    /** @var array<string, array{Closure(self): mixed, Lifetime}> */
    private array $definitions = [];
    /** @var array<string, object> */
    private array $instances = [];
    /** @var list<string> */
    private array $resolving = [];

    private ?self $root = null;
    private ?AccountContextHolder $holder = null;
    /** @var array<string, array{Closure(self): mixed, object}> */
    private array $scoped = [];

    public function scope(AccountContext $context): self
    {
        $scope = new self();
        $scope->root = $this->root ?? $this;
        $scope->holder = new AccountContextHolder($context);
        return $scope;
    }

    /** @param object|class-string $service */
    public function set(string $id, object|string $service, Lifetime $lifetime = Lifetime::Singleton): void
    {
        $this->assertRegistration($id);
        if ($lifetime === Lifetime::Singleton) {
            $this->assertSingletonType(is_object($service) ? $service::class : $service);
        }
        if (is_object($service)) {
            if ($lifetime !== Lifetime::Singleton) {
                throw new ContainerException('An instance registration must be a singleton: ' . $id);
            }
            unset($this->definitions[$id]);
            $this->instances[$id] = $service;
            return;
        }
        $this->factory($id, static fn (self $c): object => $c->autowire($service), $lifetime);
    }

    /** @param Closure(self): mixed $factory */
    public function factory(string $id, Closure $factory, Lifetime $lifetime = Lifetime::Singleton): void
    {
        $this->assertRegistration($id);
        if ($lifetime === Lifetime::Singleton) {
            $this->assertSingletonType($id);
        }
        unset($this->instances[$id]);
        $this->definitions[$id] = [$factory, $lifetime];
    }

    public function get(string $id): object
    {
        $this->assertId($id);
        if ($id === AccountContext::class || $id === AccountContextHolder::class) {
            if ($this->holder === null) {
                throw new ContainerException('Account context requires an active account scope.');
            }
            return $id === AccountContext::class ? $this->holder->current() : $this->holder;
        }
        $root = $this->root ?? $this;
        if (isset($root->instances[$id])) {
            return $root->instances[$id];
        }
        [$factory, $lifetime] = $root->definitions[$id] ?? [
            fn (): object => $this->autowire($id), Lifetime::Singleton,
        ];
        if ($lifetime === Lifetime::Singleton && $this->root !== null) {
            // Resolve every singleton on the root, even when requested through a tenant scope.
            return $root->get($id);
        }
        if ($lifetime === Lifetime::Scoped) {
            if ($this->root === null) {
                throw new ContainerException('Scoped service requires an active account scope: ' . $id);
            }
            if (isset($this->scoped[$id]) && $this->scoped[$id][0] === $factory) {
                return $this->scoped[$id][1];
            }
        }
        $cycle = array_search($id, $this->resolving, true);
        if ($cycle !== false) {
            $path = array_merge(array_slice($this->resolving, $cycle), [$id]);
            throw new ContainerException('Dependency cycle: ' . implode(' -> ', $path));
        }
        $this->resolving[] = $id;
        try {
            $service = $factory($this);
            if (!is_object($service)) {
                throw new ContainerException('Factory must return an object for service: ' . $id);
            }
            if ($lifetime === Lifetime::Singleton) {
                $this->assertSingletonType($service::class);
                $this->instances[$id] = $service;
            } elseif ($lifetime === Lifetime::Scoped) {
                $this->scoped[$id] = [$factory, $service];
            }
            return $service;
        } finally {
            array_pop($this->resolving);
        }
    }

    private function assertRegistration(string $id): void
    {
        $this->assertId($id);
        if ($this->root !== null || $id === AccountContext::class || $id === AccountContextHolder::class) {
            throw new ContainerException('Register services on the root and supply the account via scope().');
        }
    }

    private function assertSingletonType(string $class): void
    {
        if ($this->needsContext($class, [])) {
            throw new ContainerException('Account-bound services cannot be singletons: ' . $class);
        }
    }

    /** @param array<string, true> $seen */
    private function needsContext(string $class, array $seen): bool
    {
        if (in_array($class, [AccountContext::class, AccountContextHolder::class], true)) {
            return true;
        }
        $project = str_starts_with($class, 'RentalManager\\') && !str_starts_with($class, 'RentalManager\\Vendor\\');
        if (isset($seen[$class]) || !class_exists($class, $project)) {
            return false;
        }
        $seen[$class] = true;
        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $argument = $parameter->getType();
            if (
                $argument instanceof ReflectionNamedType && !$argument->isBuiltin()
                && $this->needsContext($argument->getName(), $seen)
            ) {
                return true;
            }
        }
        return false;
    }

    private function assertId(string $id): void
    {
        if ($id === '') {
            throw new ContainerException('Service id must not be empty.');
        }
    }

    private function autowire(string $class): object
    {
        if (!str_starts_with($class, 'RentalManager\\') || str_starts_with($class, 'RentalManager\\Vendor\\')) {
            throw new ContainerException('Unknown service: ' . $class
                . '; autowiring is restricted to project classes.');
        }
        if (!class_exists($class) && !interface_exists($class)) {
            throw new ContainerException('Unknown service: ' . $class);
        }
        $type = new ReflectionClass($class);
        // Check the canonical name too: aliases must not bypass the vendor/WordPress boundary.
        $name = $type->getName();
        if (!str_starts_with($name, 'RentalManager\\') || str_starts_with($name, 'RentalManager\\Vendor\\')) {
            throw new ContainerException('Autowiring is restricted to project classes: ' . $class);
        }
        if (!$type->isInstantiable()) {
            throw new ContainerException('Non-instantiable type: ' . $class . '; register an instance or factory.');
        }
        $arguments = [];
        foreach ($type->getConstructor()?->getParameters() ?? [] as $parameter) {
            if (!$parameter->isVariadic()) {
                $arguments[] = $this->argument($parameter, $class);
            }
        }
        return $type->newInstanceArgs($arguments);
    }

    private function argument(ReflectionParameter $parameter, string $class): mixed
    {
        $type = $parameter->getType();
        if (!$parameter->isPassedByReference() && $type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $name = $type->getName();
            if ($name === 'self') {
                $name = $parameter->getDeclaringClass()?->getName() ?? $name;
            } elseif ($name === 'parent') {
                $parent = $parameter->getDeclaringClass()?->getParentClass();
                $name = $parent ? $parent->getName() : $name;
            }
            $root = $this->root ?? $this;
            $contextType = $name === AccountContext::class || $name === AccountContextHolder::class;
            if (
                !$parameter->isDefaultValueAvailable()
                || isset($root->definitions[$name]) || isset($root->instances[$name])
                || ($this->holder !== null && $contextType)
            ) {
                return $this->get($name);
            }
        }
        if ($parameter->isDefaultValueAvailable() && !$parameter->isPassedByReference()) {
            return $parameter->getDefaultValue();
        }
        throw new ContainerException('Unresolvable parameter $' . $parameter->getName() . ' of ' . $class
            . '; scalar, untyped, union/intersection or reference parameters require a factory.');
    }
}
