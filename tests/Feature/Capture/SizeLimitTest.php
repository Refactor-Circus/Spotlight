<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Exceptions\PropertiesTooLargeException;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\CartProperties;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Cart;
use RefactorCircus\Spotlight\Tests\Fixtures\Polycart\Domains\Cart\Events\CartCreatedActionEvent;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * The size cap on server events (criterion 16, D-018): properties over
 * `limits.max_bytes`, JSON-encoded after redaction, drop the event and
 * report it; nothing is truncated. 64 KB by default.
 */

beforeEach(function (): void {
    Capture::hostPackages();
    Exceptions::fake();
});

it('caps properties at 64 KB by default', function (): void {
    $user = Capture::user();

    // {"blob":"…"} is 11 bytes of JSON around the value.
    event(new ProductViewedEvent($user, ['blob' => str_repeat('x', 65536 - 11)]));
    event(new ProductViewedEvent($user, ['blob' => str_repeat('x', 65536 - 10)]));

    expect(Capture::rows())->toHaveCount(1)
        ->and(strlen((string) json_encode(Capture::rows()[0]->properties)))->toBe(65536);
    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(PropertiesTooLargeException::class);
});

it('drops and reports a Trackable event over the limit', function (): void {
    config()->set('spotlight.limits.max_bytes', 100);

    event(new ProductViewedEvent(Capture::user(), ['blob' => str_repeat('x', 200)]));

    expect(Capture::rows())->toBe([]);
    Exceptions::assertReported(fn (PropertiesTooLargeException $e): bool => str_contains($e->getMessage(), '[Product Viewed]'));
});

it('drops and reports a mapped event over the limit', function (): void {
    config()->set('spotlight.limits.max_bytes', 100);
    Capture::map([CartCreatedActionEvent::class => ['as' => 'Cart Created', 'properties' => CartProperties::class]]);
    $this->actingAs(Capture::user());

    event(new CartCreatedActionEvent(new Cart('cart_1', label: str_repeat('x', 200))));

    expect(Capture::rows())->toBe([]);
    Exceptions::assertReported(fn (PropertiesTooLargeException $e): bool => str_contains($e->getMessage(), '[Cart Created]'));
});

it('drops and reports a Spotlight::track() over the limit, returning null', function (): void {
    config()->set('spotlight.limits.max_bytes', 100);

    expect(Spotlight::track('Report Exported', ['blob' => str_repeat('x', 200)], Capture::user()))->toBeNull()
        ->and(Capture::rows())->toBe([]);
    Exceptions::assertReported(PropertiesTooLargeException::class);
});

it('measures the properties after redaction', function (): void {
    config()->set('spotlight.limits.max_bytes', 100);

    event(new ProductViewedEvent(Capture::user(), ['sku' => 'A-1', 'token' => str_repeat('x', 200)]));

    expect(Capture::rows())->toHaveCount(1)
        ->and(Capture::rows()[0]->properties)->toBe(['sku' => 'A-1']);
    Exceptions::assertNothingReported();
});
