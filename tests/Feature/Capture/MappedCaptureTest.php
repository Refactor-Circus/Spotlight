<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions\InvalidEventMapException;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\CartProperties;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartSharedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * Mapped capture (criterion 4, D-020): any event class named in
 * `spotlight.events` is tracked although it is not `Trackable`, under the
 * mapped name, with properties from the mapped resolver, for the event's
 * `user` or else the signed-in user. Polycart is not a dependency: its
 * events are local fixtures of the same shape.
 */

beforeEach(function (): void {
    Capture::hostPackages();
});

it('tracks a mapped event under its name, for the signed-in user', function (): void {
    Capture::map([CartCreatedActionEvent::class => 'Cart Created']);
    $user = Capture::user();
    $this->actingAs($user);

    event(new CartCreatedActionEvent(new Cart('cart_1')));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('Cart Created')
        ->and($rows[0]->properties)->toBe([])
        ->and($rows[0]->user_type)->toBe($user->getMorphClass())
        ->and($rows[0]->user_id)->toBe((string) $user->getKey())
        ->and($rows[0]->context['source_event'])->toBe(CartCreatedActionEvent::class)
        ->and($rows[0]->context['package'])->toBe('polycart');
});

it('takes the properties from an invokable resolver, redacted', function (): void {
    Capture::map([CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => CartProperties::class]]);
    $this->actingAs(Capture::user());

    event(new CartCreatedActionEvent(new Cart('cart_1', 'wishlist', 'Birthday', 'SAVE10')));

    expect(Capture::rows()[0]->properties)->toBe(['cart_id' => 'cart_1', 'type' => 'wishlist', 'label' => 'Birthday']);
});

it('takes the properties from a [class, method] resolver and the user from the event', function (): void {
    Capture::map([CartSharedActionEvent::class => ['as' => 'Cart Shared', 'properties' => [CartProperties::class, 'shared']]]);
    $owner = Capture::user();
    $this->actingAs(Capture::user());

    event(new CartSharedActionEvent(new Cart('cart_2'), $owner));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('Cart Shared')
        ->and($rows[0]->properties)->toBe(['cart_id' => 'cart_2'])
        ->and($rows[0]->user_id)->toBe((string) $owner->getKey());
});

it('tracks any event class, such as one of Laravel\'s own', function (): void {
    Capture::map([Login::class => 'Signed In']);
    $user = Capture::user();

    event(new Login('web', $user, false));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('Signed In')
        ->and($rows[0]->user_id)->toBe((string) $user->getKey())
        ->and($rows[0]->context['source_event'])->toBe(Login::class);
});

it('stores a Trackable event that is also mapped once, under the mapped name', function (): void {
    Capture::map([ProductViewedEvent::class => 'Item Viewed']);

    event(new ProductViewedEvent(Capture::user(), ['sku' => 'A-1']));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('Item Viewed');
});

it('refuses a closure in the map, which config:cache cannot hold', function (): void {
    Exceptions::fake();
    Capture::map([CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => fn (): array => ['cart_id' => 'x']]]);
    $this->actingAs(Capture::user());

    event(new CartCreatedActionEvent(new Cart('cart_1')));

    expect(Capture::rows())->toBe([]);
    Exceptions::assertReported(fn (InvalidEventMapException $e): bool => str_contains($e->getMessage(), CartCreatedActionEvent::class));
});

it('refuses a map entry without a name', function (): void {
    Exceptions::fake();
    Capture::map([CartCreatedActionEvent::class => ['properties' => CartProperties::class]]);
    $this->actingAs(Capture::user());

    event(new CartCreatedActionEvent(new Cart('cart_1')));

    expect(Capture::rows())->toBe([]);
    Exceptions::assertReported(InvalidEventMapException::class);
});
