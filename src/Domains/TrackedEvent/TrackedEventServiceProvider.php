<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent;

use Illuminate\Contracts\Events\Dispatcher;
use RefactorCircus\Keystone\Support\ServiceProvider;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Services\EventCapture;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\Reentrancy;

/**
 * The TrackedEvent domain: capturing events as they are dispatched,
 * recording them, and reading, pruning and forgetting what is stored.
 */
final class TrackedEventServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One flag for the process: recording and delivery raise it.
        $this->app->singletonIf(Reentrancy::class);
    }

    public function boot(): void
    {
        $this->listen($this->app->make(Dispatcher::class));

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

        $registered = method_exists($events, 'getRawListeners') ? (array) $events->getRawListeners() : [];

        foreach ($listeners as $event => $listener) {
            if (! in_array($listener, (array) ($registered[$event] ?? []), true)) {
                $events->listen($event, $listener);
            }
        }
    }
}
