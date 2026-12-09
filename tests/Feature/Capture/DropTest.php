<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingActionEvent;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\OwnTrackableEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * What is never stored (criteria 5 and 6): an event with no user, events in
 * `spotlight.ignore`, Spotlight's own events, and every event while
 * `spotlight.enabled` is false.
 */

beforeEach(function (): void {
    Capture::hostPackages();
});

it('stores nothing and pushes no job for a Trackable event with no user', function (): void {
    config()->set('spotlight.queue.sync', false);
    Queue::fake();

    event(new ProductViewedEvent);

    Queue::assertNothingPushed();
    expect(Capture::rows())->toBe([]);
});

it('stores nothing and pushes no job for a mapped event with no user', function (): void {
    Capture::map([CartCreatedActionEvent::class => 'Cart Created']);
    config()->set('spotlight.queue.sync', false);
    Queue::fake();

    event(new CartCreatedActionEvent(new Cart('cart_1')));

    Queue::assertNothingPushed();
    expect(Capture::rows())->toBe([]);
});

it('returns null from Spotlight::track() with no user', function (): void {
    config()->set('spotlight.queue.sync', false);
    Queue::fake();

    expect(Spotlight::track('Product Viewed', ['sku' => 'A-1']))->toBeNull();

    Queue::assertNothingPushed();
    expect(Capture::rows())->toBe([]);
});

it('stores nothing for an event in spotlight.ignore', function (): void {
    config()->set('spotlight.ignore', [ProductViewedEvent::class]);

    event(new ProductViewedEvent(Capture::user()));

    expect(Capture::rows())->toBe([]);
});

it('stores nothing for a mapped event in spotlight.ignore', function (): void {
    Capture::map([CartCreatedActionEvent::class => 'Cart Created']);
    config()->set('spotlight.ignore', [CartCreatedActionEvent::class]);
    $this->actingAs(Capture::user());

    event(new CartCreatedActionEvent(new Cart('cart_1')));

    expect(Capture::rows())->toBe([]);
});

it('stores nothing for Spotlight\'s own events, even a Trackable or mapped one', function (): void {
    Capture::map([TrackedEventRecordingActionEvent::class => 'Recording']);
    $user = Capture::user();
    $this->actingAs($user);

    event(new OwnTrackableEvent($user));
    event(new TrackedEventRecordingActionEvent(new RecordTrackedEventData(
        uuid: '0193b5d4-0000-7000-8000-000000000001',
        event: 'Anything',
        properties: [],
        userType: $user->getMorphClass(),
        userKey: (string) $user->getKey(),
        context: [],
        occurredAt: now()->toImmutable(),
    )));

    expect(Capture::rows())->toBe([]);
});

it('stores nothing at all while spotlight.enabled is false', function (): void {
    Capture::map([CartCreatedActionEvent::class => 'Cart Created']);
    config()->set('spotlight.enabled', false);
    $user = Capture::user();
    $this->actingAs($user);

    event(new ProductViewedEvent($user));
    event(new CartCreatedActionEvent(new Cart('cart_1')));

    expect(Spotlight::track('Product Viewed', [], $user))->toBeNull()
        ->and(Capture::rows())->toBe([]);
});
