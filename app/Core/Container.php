<?php

declare(strict_types=1);

namespace DedicatedCart\Core;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Service container with singleton resolution and reflection-based autowiring.
 *
 * Classes without an explicit binding (e.g. controllers and services) have
 * their constructor type-hints resolved recursively so we avoid registering
 * every class by hand.
 */
final class Container
{
    /** @var array<string,Closure> */
    private array $bindings = [];
    /** @var array<string,mixed> */
    private array $instances = [];

    public function bind(string $id, Closure $factory): void
    {
        $this->bindings[$id] = $factory;
    }

    public function singleton(string $id, Closure $factory): void
    {
        $this->bindings[$id] = function (Container $c) use ($factory, $id) {
            if (!array_key_exists($id, $this->instances)) {
                $this->instances[$id] = $factory($c);
            }
            return $this->instances[$id];
        };
    }

    public function instance(string $id, mixed $instance): void
    {
        $this->instances[$id] = $instance;
        $this->bindings[$id] = static fn () => $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id]) || isset($this->instances[$id]);
    }

    /**
     * @return mixed
     */
    public function make(string $id)
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }
        if (isset($this->bindings[$id])) {
            return ($this->bindings[$id])($this);
        }
        if (class_exists($id)) {
            return $this->build($id);
        }
        throw new RuntimeException("No binding found for [{$id}].");
    }

    /**
     * Instantiate a class, recursively autowiring constructor dependencies.
     */
    public function build(string $class): object
    {
        $reflector = new ReflectionClass($class);
        if (!$reflector->isInstantiable()) {
            throw new RuntimeException("Class [{$class}] is not instantiable.");
        }

        $constructor = $reflector->getConstructor();
        if ($constructor === null) {
            return new $class();
        }

        $dependencies = [];
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $dependencies[] = $this->make($type->getName());
            } elseif ($parameter->isDefaultValueAvailable()) {
                $dependencies[] = $parameter->getDefaultValue();
            } elseif ($parameter->allowsNull()) {
                $dependencies[] = null;
            } else {
                throw new RuntimeException(
                    "Cannot resolve parameter \${$parameter->getName()} of [{$class}]."
                );
            }
        }

        return $reflector->newInstanceArgs($dependencies);
    }
}
