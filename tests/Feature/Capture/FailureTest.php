<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\ThrowingCartProperties;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ThrowingTrackableEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\ThrowingBus;

/*
 * Capture never breaks the host (criterion 11): whatever throws while an
 * event is captured is reported once and nothing is stored, and the code
 * that dispatched the event carries on.
 */

beforeEach(function (): void {
    Capture::hostPackages();
    Exceptions::fake();
});

it('reports a Trackable event whose trackProperties() throws, and stores nothing', function (): void {
    $user = Capture::user();
    $carriedOn = false;

    event(new ThrowingTrackableEvent($user));
    $carriedOn = true;

    expect($carriedOn)->toBeTrue()
        ->and(Capture::rows())->toBe([]);
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The shop could not describe this event.');
});

it('reports a mapped properties resolver that throws, and stores nothing', function (): void {
    Capture::map([CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => ThrowingCartProperties::class]]);
    $this->actingAs(Capture::user());
    $carriedOn = false;

    event(new CartCreatedActionEvent(new Cart('cart_1')));
    $carriedOn = true;

    expect($carriedOn)->toBeTrue()
        ->and(Capture::rows())->toBe([]);
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The cart could not be described.');
});

it('reports a job dispatch that throws, and stores nothing', function (): void {
    config()->set('spotlight.queue.sync', false);
    Bus::swap(new ThrowingBus(app()));
    $carriedOn = false;

    event(new ProductViewedEvent(Capture::user()));
    $carriedOn = true;

    expect($carriedOn)->toBeTrue()
        ->and(Capture::rows())->toBe([]);
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The queue is unavailable.');
});

it('reports a Spotlight::track() whose job dispatch throws, and returns null', function (): void {
    config()->set('spotlight.queue.sync', false);
    Bus::swap(new ThrowingBus(app()));

    expect(Spotlight::track('Product Viewed', [], Capture::user()))->toBeNull()
        ->and(Capture::rows())->toBe([]);
    Exceptions::assertReportedCount(1);
});
