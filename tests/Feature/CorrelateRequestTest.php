<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Http\Middleware\CorrelateRequest;
use RefactorCircus\Spotlight\Support\Correlation;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * The spotlight.correlate middleware (criterion 9, D-013): one correlation
 * id per request, echoed in X-Correlation-Id and shared by every event
 * tracked in the request. A valid incoming uuid is kept; anything else is
 * replaced.
 */

beforeEach(function (): void {
    Capture::hostPackages();
    $user = Capture::user();

    // A host route behind the middleware that tracks two events.
    Route::middleware('spotlight.correlate')->get('spotlight-test/checkout', function () use ($user): JsonResponse {
        event(new ProductViewedEvent($user));
        event(new ProductViewedEvent($user));

        return response()->json(['correlation_id' => app(Correlation::class)->id()]);
    })->name('spotlight-test.checkout');

    app('router')->getRoutes()->refreshNameLookups();
});

/**
 * @param  array<string, string>  $headers
 * @return TestResponse<JsonResponse>
 */
function correlatedCheckout(array $headers = []): TestResponse
{
    return test()->getJson(route('spotlight-test.checkout'), $headers);
}

it('is registered as spotlight.correlate', function (): void {
    expect(app('router')->getMiddleware()['spotlight.correlate'] ?? null)->toBe(CorrelateRequest::class);
});

it('sets one correlation id per request, echoes it and shares it with every tracked event', function (): void {
    $response = correlatedCheckout()->assertOk();
    $id = $response->headers->get('X-Correlation-Id');

    expect(Str::isUuid((string) $id))->toBeTrue()
        ->and($response->json('correlation_id'))->toBe($id)
        ->and(array_map(fn (TrackedEventModel $row): mixed => $row->context['correlation_id'], Capture::rows()))->toBe([$id, $id]);
});

it('gives a second request a different id', function (): void {
    $first = correlatedCheckout()->headers->get('X-Correlation-Id');
    $second = correlatedCheckout()->headers->get('X-Correlation-Id');

    expect($second)->not->toBe($first)
        ->and(array_map(fn (TrackedEventModel $row): mixed => $row->context['correlation_id'], Capture::rows()))->toBe([$first, $first, $second, $second]);
});

it('keeps an incoming X-Correlation-Id that is a valid uuid', function (): void {
    $incoming = (string) Str::uuid();

    correlatedCheckout(['X-Correlation-Id' => $incoming])->assertHeader('X-Correlation-Id', $incoming);

    expect(Capture::rows()[0]->context['correlation_id'])->toBe($incoming);
});

it('replaces an incoming X-Correlation-Id that is not a uuid', function (string $incoming): void {
    $id = correlatedCheckout(['X-Correlation-Id' => $incoming])->headers->get('X-Correlation-Id');

    expect($id)->not->toBe($incoming)
        ->and(Str::isUuid((string) $id))->toBeTrue()
        ->and(Capture::rows()[0]->context['correlation_id'])->toBe($id);
})->with([
    'not-a-uuid',
    '<script>alert(1)</script>',
    '00000000-0000-0000-0000-00000000000g',
    str_repeat('a', 500),
]);
