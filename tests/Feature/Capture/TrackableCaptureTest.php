<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\OrderCompletedEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * Trackable capture (criterion 3): dispatching any `Trackable` event with a
 * user stores exactly one tracked event, named by trackAs(), with the
 * redacted trackProperties(), the user's morph type and key, and the time it
 * happened. `queue.sync` is on in the base TestCase, so it is stored inline.
 */

beforeEach(function (): void {
    Capture::hostPackages();
});

it('stores exactly one tracked event for a Trackable event', function (): void {
    Carbon::setTestNow('2026-12-09 14:49:00');
    $user = Capture::user();

    event(new OrderCompletedEvent($user, 'ord_1', 4200));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('Order Completed')
        ->and($rows[0]->properties)->toBe(['order_id' => 'ord_1', 'total' => 4200, 'currency' => 'USD'])
        ->and($rows[0]->user_type)->toBe($user->getMorphClass())
        ->and($rows[0]->user_id)->toBe((string) $user->getKey())
        ->and($rows[0]->occurred_at->toDateTimeString())->toBe('2026-12-09 14:49:00')
        ->and(Str::isUuid($rows[0]->uuid))->toBeTrue()
        ->and($rows[0]->user?->is($user))->toBeTrue();
});

it('names the event from TracksEvent and records the signed-in user', function (): void {
    $user = Capture::user();
    $this->actingAs($user);

    event(new ProductViewedEvent(properties: ['sku' => 'A-1']));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('Product Viewed')
        ->and($rows[0]->properties)->toBe(['sku' => 'A-1'])
        ->and($rows[0]->user_id)->toBe((string) $user->getKey());
});

it('stores the redacted trackProperties', function (): void {
    event(new ProductViewedEvent(Capture::user(), [
        'sku' => 'A-1',
        'password' => 'hunter2',
        'payment' => ['cvv' => '123', 'brand' => 'visa'],
    ]));

    expect(Capture::rows()[0]->properties)->toBe(['sku' => 'A-1', 'payment' => ['brand' => 'visa']]);
});

it('stores one row per dispatch', function (): void {
    $user = Capture::user();

    event(new ProductViewedEvent($user));
    event(new ProductViewedEvent($user));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->uuid)->not->toBe($rows[1]->uuid);
});
