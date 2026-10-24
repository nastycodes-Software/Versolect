<?php

declare(strict_types=1);

namespace Versolect\Core;

use Versolect\Core\Container\Container;
use Versolect\Core\Events\EventDispatcherInterface;
use Versolect\Core\Providers\ServiceProviderInterface;

/**
 * Application context (the composition root).
 *
 * Owns the service container and the event dispatcher and is responsible for
 * registering and booting every service provider. Domain code should depend on
 * the container and dispatcher, not on this class directly.
 */
final class Application
{
    private Container $container;

    /**
     * @var list<class-string<ServiceProviderInterface>>
     */
    private array $providers = [];

    private bool $booted = false;

    public function __construct(?Container $container = null)
    {
        $this->container = $container ?? new Container();
    }

    public function container(): Container
    {
        return $this->container;
    }

    /**
     * @param class-string<ServiceProviderInterface> $provider
     */
    public function registerProvider(string $provider): self
    {
        $this->providers[] = $provider;

        return $this;
    }

    /**
     * @param list<class-string<ServiceProviderInterface>> $providers
     */
    public function registerProviders(array $providers): self
    {
        foreach ($providers as $provider) {
            $this->registerProvider($provider);
        }

        return $this;
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        // Core services are always available.
        if (!$this->container->has(Container::class)) {
            $this->container->instance(Container::class, $this->container);
        }

        foreach ($this->providers as $providerClass) {
            /** @var ServiceProviderInterface $provider */
            $provider = $this->container->get($providerClass);
            $provider->register($this->container);
        }

        $dispatcher = $this->container->get(EventDispatcherInterface::class);

        foreach ($this->providers as $providerClass) {
            /** @var ServiceProviderInterface $provider */
            $provider = $this->container->get($providerClass);
            $provider->boot($this->container);
        }

        // Re-dispatch any deferred subscribers registered before boot.
        foreach ($this->deferredSubscribers as $subscriber) {
            $dispatcher->subscribe($subscriber);
        }

        $this->booted = true;
    }

    /**
     * @var array<int, \Versolect\Core\Events\SubscriberInterface>
     */
    private array $deferredSubscribers = [];

    public function registerSubscriber(\Versolect\Core\Events\SubscriberInterface $subscriber): void
    {
        if (!$this->booted) {
            $this->deferredSubscribers[] = $subscriber;

            return;
        }

        $this->container->get(EventDispatcherInterface::class)->subscribe($subscriber);
    }

    public function dispatcher(): EventDispatcherInterface
    {
        return $this->container->get(EventDispatcherInterface::class);
    }

    public function booted(): bool
    {
        return $this->booted;
    }
}
