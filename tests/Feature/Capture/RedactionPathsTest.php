<?php

declare(strict_types=1);

use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\CartProperties;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * Redaction on every server path into storage (criterion 10): a secret in
 * Trackable properties, a mapped event's resolved properties, or
 * Spotlight::track() never reaches the stored row, nor does a key listed in
 * `spotlight.redact`. (POST /track is tested with its route.)
 */

const SPOTLIGHT_SECRET = 'spotlight-test-secret-value-never-stored';

beforeEach(function (): void {
    Capture::hostPackages();
    config()->set('spotlight.redact', ['email']);
});

it('keeps secrets in Trackable properties out of storage', function (): void {
    event(new ProductViewedEvent(Capture::user(), [
        'sku' => 'A-1',
        'apiKey' => SPOTLIGHT_SECRET,
        'checkout' => ['payment' => ['card_number' => SPOTLIGHT_SECRET]],
        'customer_email' => SPOTLIGHT_SECRET,
    ]));

    expect(Capture::rows())->toHaveCount(1)
        ->and(Capture::raw())->not->toContain(SPOTLIGHT_SECRET)
        ->and(Capture::rows()[0]->properties)->toBe(['sku' => 'A-1', 'checkout' => ['payment' => []]]);
});

it('keeps secrets in a mapped event\'s properties out of storage', function (): void {
    Capture::map([CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => CartProperties::class]]);
    $this->actingAs(Capture::user());

    event(new CartCreatedActionEvent(new Cart('cart_1', couponCode: SPOTLIGHT_SECRET)));

    expect(Capture::rows())->toHaveCount(1)
        ->and(Capture::raw())->not->toContain(SPOTLIGHT_SECRET);
});

it('keeps secrets passed to Spotlight::track() out of storage', function (): void {
    Spotlight::track('Checkout Started', [
        'step' => 1,
        'Authorization' => 'Bearer '.SPOTLIGHT_SECRET,
        'email' => SPOTLIGHT_SECRET,
    ], Capture::user());

    expect(Capture::rows())->toHaveCount(1)
        ->and(Capture::raw())->not->toContain(SPOTLIGHT_SECRET)
        ->and(Capture::rows()[0]->properties)->toBe(['step' => 1]);
});
