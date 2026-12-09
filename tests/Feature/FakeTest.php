<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\ExpectationFailedException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Enums\TrackedEventName;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Testing\SpotlightFake;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\CartProperties;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\OrderCompletedEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * Spotlight::fake() (criterion 37): nothing is stored, sent or started, yet
 * the same user resolution, redaction, size limit and destination filters
 * run, so a host's test can assert what would have been tracked and where it
 * would have gone.
 */

beforeEach(function (): void {
    Capture::hostPackages();

    Destinations::configure([
        'segment' => ['driver' => 'segment', 'events' => ['*'], 'write_key' => 'wk_fake'],
        'search' => ['driver' => 'elasticsearch', 'events' => ['Product*'], 'index' => 'tracked-events'],
    ]);
});

/**
 * Nothing reached storage, the queue, Impex or the network.
 */
function fakeLeftNoTrace(): void
{
    expect(TrackedEventModel::query()->count())->toBe(0)
        ->and(RunModel::query()->count())->toBe(0)
        ->and(MessageModel::query()->count())->toBe(0);

    Queue::assertNothingPushed();
    Http::assertNothingSent();
}

it('stores, queues, starts and sends nothing for the facade\'s track()', function (bool $sync): void {
    config()->set('spotlight.queue.sync', $sync);
    Queue::fake();
    $fake = Spotlight::fake();

    $tracked = Spotlight::track('Order Completed', ['order_id' => 'o_1'], Capture::user());

    fakeLeftNoTrace();
    expect($tracked)->toBeInstanceOf(TrackedEventModel::class)
        ->and($tracked?->exists)->toBeFalse()
        ->and($tracked?->event)->toBe('Order Completed');
    $fake->assertTracked('Order Completed');
})->with(['inline' => true, 'queued' => false]);

it('stores, queues, starts and sends nothing for a Trackable event', function (): void {
    config()->set('spotlight.queue.sync', false);
    Queue::fake();
    $fake = Spotlight::fake();

    event(new ProductViewedEvent(Capture::user(), ['sku' => 'A-1']));

    fakeLeftNoTrace();
    $fake->assertTracked('Product Viewed', fn (string $name, array $properties): bool => $properties === ['sku' => 'A-1']);
});

it('stores, queues, starts and sends nothing for a mapped event', function (): void {
    config()->set('spotlight.queue.sync', false);
    Queue::fake();
    Capture::map([CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => CartProperties::class]]);
    $this->actingAs(Capture::user());
    $fake = Spotlight::fake();

    event(new CartCreatedActionEvent(new Cart('cart_1', 'wishlist', 'Birthday', 'SAVE10')));

    fakeLeftNoTrace();
    $fake->assertTracked('Cart Created');
});

it('passes the name, the redacted properties and the resolved user to the callback', function (): void {
    $user = Capture::user();
    $fake = Spotlight::fake();

    event(new OrderCompletedEvent($user, 'o_1', 4200));
    Spotlight::track('Signed Up', ['plan' => 'pro', 'password' => 'hunter2', 'nested' => ['api_key' => 'k', 'ok' => 1]], $user);

    $fake->assertTracked('Order Completed', fn (string $name, array $properties, Authenticatable $tracked): bool => $name === 'Order Completed'
        && $properties === ['order_id' => 'o_1', 'total' => 4200, 'currency' => 'USD']
        && $tracked->getAuthIdentifier() === $user->getAuthIdentifier());
    $fake->assertTracked('Signed Up', fn (string $name, array $properties): bool => $properties === ['plan' => 'pro', 'nested' => ['ok' => 1]]);
});

it('redacts a mapped event\'s resolved properties', function (): void {
    Capture::map([CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => CartProperties::class]]);
    $user = Capture::user();
    $this->actingAs($user);
    $fake = Spotlight::fake();

    event(new CartCreatedActionEvent(new Cart('cart_1', 'wishlist', 'Birthday', 'SAVE10')));

    $fake->assertTracked('Cart Created', fn (string $name, array $properties, Authenticatable $tracked): bool => $properties === ['cart_id' => 'cart_1', 'type' => 'wishlist', 'label' => 'Birthday']
        && $tracked->getAuthIdentifier() === $user->getAuthIdentifier());
});

it('resolves the signed-in user when none is given', function (): void {
    $user = Capture::user();
    $this->actingAs($user);
    $fake = Spotlight::fake();

    Spotlight::track('Report Exported');

    $fake->assertTracked('Report Exported', fn (string $name, array $properties, Authenticatable $tracked): bool => $tracked->getAuthIdentifier() === $user->getAuthIdentifier());
});

it('tracks nothing without a user', function (): void {
    $fake = Spotlight::fake();

    $tracked = Spotlight::track('Report Exported');
    event(new ProductViewedEvent(null, ['sku' => 'A-1']));

    expect($tracked)->toBeNull();
    $fake->assertNothingTracked();
});

it('tracks nothing over the size limit', function (): void {
    config()->set('spotlight.limits.max_bytes', 64);
    $fake = Spotlight::fake();

    $tracked = Spotlight::track('Report Exported', ['blob' => str_repeat('x', 100)], Capture::user());

    expect($tracked)->toBeNull();
    $fake->assertNotTracked('Report Exported');
});

it('tracks nothing while tracking is off', function (): void {
    config()->set('spotlight.enabled', false);
    $fake = Spotlight::fake();

    Spotlight::track('Report Exported', [], Capture::user());
    event(new ProductViewedEvent(Capture::user()));

    $fake->assertNothingTracked();
});

it('tracks nothing for an ignored event', function (): void {
    config()->set('spotlight.ignore', [ProductViewedEvent::class]);
    $fake = Spotlight::fake();

    event(new ProductViewedEvent(Capture::user()));

    $fake->assertNotTracked('Product Viewed');
});

it('records each destination whose events filter matches', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track(TrackedEventName::OrderCompleted, [], Capture::user());
    Spotlight::track(TrackedEventName::ProductViewed, [], Capture::user());

    $fake->assertSentTo('segment', 'Order Completed');
    $fake->assertSentTo('segment', TrackedEventName::ProductViewed);
    $fake->assertSentTo('search', 'Product Viewed');

    expect($fake->sent())->toBe([
        ['destination' => 'segment', 'event' => 'Order Completed'],
        ['destination' => 'segment', 'event' => 'Product Viewed'],
        ['destination' => 'search', 'event' => 'Product Viewed'],
    ]);
});

it('records no destination when none is configured', function (): void {
    Destinations::configure([]);
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', [], Capture::user());

    $fake->assertTracked('Order Completed');

    expect($fake->sent())->toBe([]);
});

// Each assertion passes when it should and fails when it should not.

it('passes assertTracked for a tracked event', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', ['total' => 10], Capture::user());

    $fake->assertTracked('Order Completed');
    $fake->assertTracked('Order Completed', fn (string $name, array $properties): bool => $properties['total'] === 10);
});

it('fails assertTracked for an event never tracked', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', [], Capture::user());

    $this->expectException(ExpectationFailedException::class);
    $this->expectExceptionMessage('The expected [Order Refunded] event was not tracked.');

    $fake->assertTracked('Order Refunded');
});

it('fails assertTracked when no tracked event passes the callback', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', ['total' => 10], Capture::user());

    $this->expectException(ExpectationFailedException::class);

    $fake->assertTracked('Order Completed', fn (string $name, array $properties): bool => $properties['total'] === 99);
});

it('passes assertNotTracked for an event never tracked', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', ['total' => 10], Capture::user());

    $fake->assertNotTracked('Order Refunded');
    $fake->assertNotTracked('Order Completed', fn (string $name, array $properties): bool => $properties['total'] === 99);
});

it('fails assertNotTracked for a tracked event', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', [], Capture::user());

    $this->expectException(ExpectationFailedException::class);
    $this->expectExceptionMessage('The unexpected [Order Completed] event was tracked.');

    $fake->assertNotTracked('Order Completed');
});

it('passes assertNothingTracked when nothing was tracked', function (): void {
    $fake = Spotlight::fake();

    $fake->assertNothingTracked();

    expect($fake->tracked())->toBe([]);
});

it('fails assertNothingTracked once an event is tracked', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', [], Capture::user());

    $this->expectException(ExpectationFailedException::class);
    $this->expectExceptionMessage('1 unexpected event was tracked: [Order Completed].');

    $fake->assertNothingTracked();
});

it('passes assertSentTo for a destination whose filter matches', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Product Viewed', [], Capture::user());

    $fake->assertSentTo('search', 'Product Viewed');
});

it('fails assertSentTo for a destination whose filter does not match', function (): void {
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', [], Capture::user());

    $this->expectException(ExpectationFailedException::class);
    $this->expectExceptionMessage('The [Order Completed] event was not sent to the [search] destination.');

    $fake->assertSentTo('search', 'Order Completed');
});

it('fails assertSentTo for an event never tracked', function (): void {
    $fake = Spotlight::fake();

    $this->expectException(ExpectationFailedException::class);

    $fake->assertSentTo('segment', 'Order Completed');
});

it('lists what was tracked, filtered by name and callback', function (): void {
    $user = Capture::user();
    $fake = Spotlight::fake();

    Spotlight::track('Order Completed', ['total' => 10], $user);
    Spotlight::track('Order Completed', ['total' => 20], $user);
    Spotlight::track('Product Viewed', [], $user);

    expect($fake->tracked())->toHaveCount(3)
        ->and($fake->tracked('Order Completed'))->toHaveCount(2)
        ->and($fake->tracked(TrackedEventName::OrderCompleted, fn (string $name, array $properties): bool => $properties['total'] === 20))->toHaveCount(1)
        ->and($fake->tracked('Order Completed')[0]['properties'])->toBe(['total' => 10])
        ->and($fake->tracked('Order Completed')[0]['user'])->toBe($user)
        ->and($fake->tracked('Order Completed')[0]['destinations'])->toBe(['segment']);
});

it('is the container\'s fake until another replaces it', function (): void {
    $fake = Spotlight::fake();

    expect(app(SpotlightFake::class))->toBe($fake);
});
