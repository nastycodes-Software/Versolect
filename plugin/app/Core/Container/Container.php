<?php

declare(strict_types=1);

namespace Versolect\Core\Container;

use Closure;
use Versolect\Core\Exceptions\ContainerException;
use Versolect\Core\Exceptions\NotFoundException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

// Names of classes, for developers.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Lightweight, PSR-11-like service container with reflection based
 * autowiring and explicit binding support.
 *
 * Design goals: zero external dependencies, predictable resolution order
 * (explicit binding -> shared singleton -> autowired transient) and clear
 * error messages when a dependency cannot be resolved.
 */
final class Container
{
    /**
     * @var array<string, mixed> Resolved shared instances.
     */
    private array $instances = [];

    /**
     * @var array<string, Closure> Factory bindings (always produce new instances unless shared).
     */
    private array $bindings = [];

    /**
     * @var array<string, bool> Whether a binding is a shared singleton.
     */
    private array $shared = [];

    /**
     * Bind an abstract type to a concrete factory. By default the binding is
     * resolved as a shared singleton.
     *
     * @param string              $abstract
     * @param Closure|string|null $concrete
     * @param bool                $shared
     */
    public function bind(string $abstract, Closure|string|null $concrete = null, bool $shared = true): void
    {
        if ($concrete === null) {
            $concrete = $abstract;
        }

        $factory = $concrete instanceof Closure
            ? $concrete
            : fn (Container $container) => $container->autowire((string) $concrete);

        $this->bindings[$abstract] = $factory;
        $this->shared[$abstract] = $shared;

        if ($shared) {
            unset($this->instances[$abstract]);
        }
    }

    /**
     * Bind a concrete instance as a shared singleton.
     */
    public function instance(string $abstract, mixed $instance): void
    {
        $this->instances[$abstract] = $instance;
        $this->shared[$abstract] = true;
    }

    /**
     * Resolve and return a shared instance (singleton semantics for bound types).
     */
    public function singleton(string $abstract, Closure|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * Resolve a type from the container.
     *
     * @param string $id
     * @return mixed
     * @throws NotFoundException
     * @throws ContainerException
     */
    public function get(string $id): mixed
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (isset($this->bindings[$id])) {
            $instance = ($this->bindings[$id])($this);

            if ($this->shared[$id] ?? true) {
                $this->instances[$id] = $instance;
            }

            return $instance;
        }

        return $this->autowire($id);
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->bindings[$id]) || class_exists($id);
    }

    /**
     * Build a class using reflection, resolving constructor dependencies.
     *
     * @param string $class
     * @return object
     * @throws ContainerException
     * @throws NotFoundException
     */
    public function autowire(string $class): object
    {
        if (!class_exists($class) && !interface_exists($class)) {
            throw new NotFoundException(sprintf('Unable to resolve unresolvable type "%s".', $class));
        }

        $reflector = new ReflectionClass($class);

        if (!$reflector->isInstantiable()) {
            throw new ContainerException(sprintf('Type "%s" is not instantiable.', $class));
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return $reflector->newInstance();
        }

        $arguments = [];

        foreach ($constructor->getParameters() as $parameter) {
            $arguments[] = $this->resolveParameter($parameter, $class);
        }

        return $reflector->newInstanceArgs($arguments);
    }

    /**
     * @throws ContainerException
     * @throws NotFoundException
     */
    private function resolveParameter(ReflectionParameter $parameter, string $caller): mixed
    {
        $type = $parameter->getType();

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $dependency = $type->getName();

            if ($this->has($dependency)) {
                return $this->get($dependency);
            }

            if (class_exists($dependency) || interface_exists($dependency)) {
                return $this->get($dependency);
            }
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        if ($parameter->isOptional()) {
            return null;
        }

        throw new ContainerException(
            sprintf('Cannot resolve parameter "$%s" of "%s".', $parameter->getName(), $caller)
        );
    }

    /**
     * Resolve a callable by injecting its typed parameters. Useful for
     * controller actions and CLI commands.
     *
     * @param callable             $callable
     * @param array<string, mixed> $provided
     * @return mixed
     */
    public function call(callable $callable, array $provided = []): mixed
    {
        $reflection = is_array($callable)
            ? (new ReflectionClass($callable[0]))->getMethod($callable[1])
            : new \ReflectionFunction(Closure::fromCallable($callable));

        $arguments = [];

        foreach ($reflection->getParameters() as $parameter) {
            $name = $parameter->getName();

            if (array_key_exists($name, $provided)) {
                $arguments[] = $provided[$name];
                continue;
            }

            $arguments[] = $this->resolveParameter($parameter, 'callable');
        }

        return $callable(...$arguments);
    }
}
