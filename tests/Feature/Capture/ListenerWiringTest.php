<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Spotlight\Contracts\Trackable;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Services\EventCapture;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\EventCaptureSpy;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartSharedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\UnrelatedEvent;

/*
 * Listener wiring (criterion 7): Spotlight listens for `Trackable`, the
 * mapped classes and those packages name, never for every event, so an unrelated event runs no
 * Spotlight code.
 */

beforeEach(function (): void {
    Capture::hostPackages();
    Capture::map([
        CartCreatedActionEvent::class => 'Cart Created',
        CartSharedActionEvent::class => ['as' => 'Cart Shared'],
    ]);
});

/**
 * Spotlight's listeners, by the event each is registered for.
 *
 * @return array<string, list<mixed>>
 */
function spotlightListeners(): array
{
    $listeners = [];

    foreach (Event::getRawListeners() as $event => $registered) {
        foreach ($registered as $listener) {
            if (is_array($listener) && ($listener[0] ?? null) === EventCapture::class) {
                $listeners[$event][] = $listener;
            }
        }
    }

    return $listeners;
}

it('registers no wildcard listener', function (): void {
    $keys = array_keys(Event::getRawListeners());

    expect($keys)->not->toContain('*')
        ->and(array_filter($keys, fn (string $key): bool => str_contains($key, '*')))->toBe([]);
});

it('listens for Trackable, every mapped class and the classes packages name, and nothing else', function (): void {
    $named = [];

    foreach (app(PackageRegistry::class)->all() as $package) {
        $named = [...$named, ...array_keys((array) config($package->configKey('spotlight.events'), []))];
    }

    expect(array_keys(spotlightListeners()))->toEqualCanonicalizing([
        Trackable::class,
        CartCreatedActionEvent::class,
        CartSharedActionEvent::class,
        ...$named,
    ]);
});

it('registers each listener once, however often the domain boots', function (): void {
    Capture::map([CartCreatedActionEvent::class => 'Cart Created']);

    expect(spotlightListeners()[Trackable::class])->toHaveCount(1)
        ->and(spotlightListeners()[CartCreatedActionEvent::class])->toHaveCount(1);
});

it('runs no Spotlight code for an unrelated event', function (): void {
    $spy = new EventCaptureSpy;
    app()->instance(EventCapture::class, $spy);
    $user = Capture::user();

    event(new UnrelatedEvent($user));
    event('some.string.event', [$user]);

    expect($spy->calls)->toBe(0);

    // The spy is wired: the events Spotlight listens for do reach it.
    event(new ProductViewedEvent($user));
    event(new CartCreatedActionEvent(new Cart('cart_1')));

    expect($spy->calls)->toBe(2);
});
