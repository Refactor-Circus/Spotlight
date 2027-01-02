<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\ServiceProvider;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Services\EventCapture;

/**
 * The TrackedEvent domain: capturing events as they are dispatched,
 * recording them, and reading, pruning and forgetting what is stored.
 */
final class TrackedEventServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->listen($this->app->make(Dispatcher::class));

        // Once every provider has booted, so each package's config is there.
        $this->app->booted(fn () => $this->listenForPackages($this->app->make(Dispatcher::class)));

        // Track, list and show events, forget a user: in the API group.
        $this->loadApiRoutesFrom(__DIR__.'/routes.php');
    }

    /**
     * Listen for `Trackable` and each class mapped in `spotlight.events`,
     * and never for every event, so an unrelated event runs no Spotlight
     * code. Each listener is added once, however often the domain boots.
     */
    private function listen(Dispatcher $events): void
    {
        $listeners = [Trackable::class => [EventCapture::class, 'handleTrackable']];

        foreach (array_keys((array) config('spotlight.events', [])) as $class) {
            if (is_string($class) && $class !== '' && $class !== Trackable::class && ! str_contains($class, '*')) {
                $listeners[$class] = [EventCapture::class, 'handleMapped'];
            }
        }

        $this->add($events, $listeners);
    }

    /**
     * Listen for each class a package names in `{key}.spotlight.events`.
     */
    private function listenForPackages(Dispatcher $events): void
    {
        $listeners = [];

        foreach ($this->app->make(PackageRegistry::class)->all() as $package) {
            foreach (array_keys(EventCapture::packageEvents($package, $this->app->make(Repository::class))) as $class) {
                if (is_string($class) && $class !== '' && ! str_contains($class, '*')) {
                    $listeners[$class] = [EventCapture::class, 'handlePackage'];
                }
            }
        }

        $this->add($events, $listeners);
    }

    /**
     * @param  array<string, array{0: class-string, 1: string}>  $listeners
     */
    private function add(Dispatcher $events, array $listeners): void
    {
        $registered = method_exists($events, 'getRawListeners') ? (array) $events->getRawListeners() : [];

        foreach ($listeners as $event => $listener) {
            if (! in_array($listener, (array) ($registered[$event] ?? []), true)) {
                $events->listen($event, $listener);
            }
        }
    }
}
