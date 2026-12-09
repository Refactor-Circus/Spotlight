<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\TrackedEventServiceProvider;
use RefactorCircus\Spotlight\Support\Tables;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;

/*
 * POST {prefix}/track (criterion 31): the client path. A signed-in user of
 * one of `client.guards` tracks an allowed event; the server owns the user,
 * time, context and id.
 */

beforeEach(function (): void {
    config()->set('spotlight.client.events', ['Product Viewed', 'Order Completed']);
});

it('tracks an allowed event for the signed-in user and answers 202 with its id', function (): void {
    $user = Capture::user();

    $response = $this->actingAs($user)->postJson(route('spotlight.track.store'), [
        'event' => 'Product Viewed',
        'properties' => ['sku' => 'A-1', 'price' => 12.5],
    ])->assertStatus(202);

    $row = TrackedEventModel::query()->sole();

    $response->assertJsonPath('data.id', $row->uuid);

    expect($row->event)->toBe('Product Viewed')
        ->and($row->properties)->toBe(['sku' => 'A-1', 'price' => 12.5])
        ->and($row->user_type)->toBe($user->getMorphClass())
        ->and($row->user_id)->toBe((string) $user->getKey());
});

it('tracks an event sent with no properties', function (): void {
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Order Completed'])
        ->assertStatus(202);

    expect(TrackedEventModel::query()->sole()->properties)->toBe([]);
});

it('answers a guest 401 and stores nothing', function (): void {
    $this->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])->assertUnauthorized();

    expect(TrackedEventModel::query()->count())->toBe(0);
});

it('refuses an event that is not on the client allowlist with 422 on event', function (): void {
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Refund Issued'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('event');

    expect(TrackedEventModel::query()->count())->toBe(0);
});

it('accepts no client event on a fresh install', function (): void {
    config()->set('spotlight.client.events', []);

    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])
        ->assertJsonValidationErrors('event');
});

it('refuses properties over the count limit with 422 on properties', function (): void {
    config()->set('spotlight.client.max_properties', 2);

    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed', 'properties' => ['a' => 1, 'b' => 2, 'c' => 3]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('properties');

    expect(TrackedEventModel::query()->count())->toBe(0);
});

it('refuses properties nested deeper than the depth limit with 422 on properties', function (): void {
    config()->set('spotlight.client.max_depth', 2);

    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed', 'properties' => ['a' => ['b' => ['c' => 1]]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('properties');

    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed', 'properties' => ['a' => ['b' => 1]]])
        ->assertStatus(202);
});

it('refuses properties that are a list rather than an object', function (): void {
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed', 'properties' => ['a', 'b']])
        ->assertJsonValidationErrors('properties');
});

it('answers 413 for a body over client.max_bytes before validating it', function (): void {
    config()->set('spotlight.client.max_bytes', 200);

    // Invalid as well as large: a 422 would mean validation ran first.
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Not Allowed', 'properties' => ['note' => str_repeat('x', 300)]])
        ->assertStatus(413)
        ->assertJsonMissingPath('errors');

    expect(TrackedEventModel::query()->count())->toBe(0);
});

it('rate-limits each user, with Retry-After, until the window passes', function (): void {
    config()->set('spotlight.client.rate_limit', ['attempts' => 2, 'decay_seconds' => 60]);
    Carbon::setTestNow('2026-12-09 12:00:00');

    $user = Capture::user();
    $other = Capture::user();
    $body = ['event' => 'Product Viewed'];

    $this->actingAs($user)->postJson(route('spotlight.track.store'), $body)->assertStatus(202);
    $this->actingAs($user)->postJson(route('spotlight.track.store'), $body)->assertStatus(202);

    $limited = $this->actingAs($user)->postJson(route('spotlight.track.store'), $body)->assertStatus(429);

    expect((int) $limited->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);

    // Another user has a window of their own.
    $this->actingAs($other)->postJson(route('spotlight.track.store'), $body)->assertStatus(202);

    Carbon::setTestNow('2026-12-09 12:01:01');

    $this->actingAs($user)->postJson(route('spotlight.track.store'), $body)->assertStatus(202);

    expect(TrackedEventModel::query()->count())->toBe(4);
});

it('uses a message_id as the event id and stores a repeat from the same user once', function (): void {
    $user = Capture::user();
    $messageId = (string) Str::uuid();
    $body = ['event' => 'Order Completed', 'properties' => ['total' => 10], 'message_id' => $messageId];

    $this->actingAs($user)->postJson(route('spotlight.track.store'), $body)
        ->assertStatus(202)
        ->assertJsonPath('data.id', $messageId);

    $this->actingAs($user)->postJson(route('spotlight.track.store'), [...$body, 'properties' => ['total' => 99]])
        ->assertStatus(202)
        ->assertJsonPath('data.id', $messageId)
        ->assertJsonPath('data.properties.total', 10);

    expect(TrackedEventModel::query()->sole()->uuid)->toBe($messageId);
});

it('refuses a message_id another user already sent with 422 on message_id', function (): void {
    $messageId = (string) Str::uuid();
    $body = ['event' => 'Order Completed', 'message_id' => $messageId];

    $this->actingAs(Capture::user())->postJson(route('spotlight.track.store'), $body)->assertStatus(202);

    $this->actingAs(Capture::user())->postJson(route('spotlight.track.store'), $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message_id');

    expect(TrackedEventModel::query()->count())->toBe(1);
});

it('refuses a message_id another user stored in the race after the first check, without showing their event', function (): void {
    $messageId = (string) Str::uuid();

    // Another user's request stores the same message_id between this
    // request's ownership check and its insert, so the insert is ignored.
    Event::listen(TrackedEventRecordingActionEvent::class, function () use ($messageId): void {
        Tables::db()->table(Tables::name('tracked_events'))->insert([
            'uuid' => $messageId,
            'user_type' => 'admin',
            'user_id' => '999',
            'event' => 'Order Completed',
            'properties' => json_encode(['secret' => 'theirs']),
            'context' => '{}',
            'occurred_at' => now()->format('Y-m-d H:i:s'),
            'created_at' => now()->format('Y-m-d H:i:s'),
        ]);
    });

    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Order Completed', 'message_id' => $messageId])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message_id')
        ->assertDontSee('theirs');

    expect(TrackedEventModel::query()->sole()->user_id)->toBe('999');
});

it('refuses a message_id that is not a uuid with 422 on message_id', function (): void {
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Order Completed', 'message_id' => 'order-42'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message_id');
});

it('ignores the time, user, context and id a client sends', function (): void {
    Carbon::setTestNow('2026-12-09 12:00:00');

    $user = Capture::user();
    $someoneElse = Capture::user();

    $response = $this->actingAs($user)->postJson(route('spotlight.track.store'), [
        'event' => 'Product Viewed',
        'occurred_at' => '2001-01-01T00:00:00Z',
        'user_id' => $someoneElse->getKey(),
        'context' => ['surface' => 'forged', 'source' => 'server'],
        'id' => 'forged-id',
    ])->assertStatus(202);

    $row = TrackedEventModel::query()->sole();

    expect($row->occurred_at->equalTo(Carbon::now()))->toBeTrue()
        ->and($row->user_id)->toBe((string) $user->getKey())
        ->and($row->context['source'])->toBe('client')
        ->and($row->context['surface'])->toBe('http')
        ->and($row->context)->not->toHaveKey('forged')
        ->and($row->uuid)->not->toBe('forged-id')
        ->and(Str::isUuid($row->uuid))->toBeTrue();

    $response->assertJsonPath('data.id', $row->uuid);
});

it('stores client events with context.source = client', function (): void {
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])
        ->assertStatus(202)
        ->assertJsonPath('data.context.source', 'client');
});

it('redacts the properties a client sends before they are stored', function (): void {
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), [
            'event' => 'Product Viewed',
            'properties' => ['sku' => 'A-1', 'password' => 'hunter2-client', 'card' => ['cvv' => '999-client']],
        ])
        ->assertStatus(202);

    expect(TrackedEventModel::query()->sole()->properties)->toBe(['sku' => 'A-1', 'card' => []])
        ->and(Capture::raw())->not->toContain('hunter2-client')
        ->and(Capture::raw())->not->toContain('999-client');
});

it('dispatches the track event pair', function (): void {
    Event::fake([EventTrackingActionEvent::class, EventTrackedActionEvent::class]);

    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])
        ->assertStatus(202);

    Event::assertDispatched(EventTrackingActionEvent::class, fn (EventTrackingActionEvent $event): bool => $event->data->event === 'Product Viewed');
    Event::assertDispatched(EventTrackedActionEvent::class, fn (EventTrackedActionEvent $event): bool => $event->trackedEvent->event === 'Product Viewed');
});

it('accepts nothing and stores nothing while tracking is off', function (): void {
    config()->set('spotlight.enabled', false);

    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])
        ->assertStatus(202);

    expect(TrackedEventModel::query()->count())->toBe(0);
});

it('authenticates with the guards in client.guards, not the API middleware', function (): void {
    $user = Capture::user();

    // Default: Passport's api guard only, so a web session is a guest here.
    $this->actingAs($user, 'web')
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])
        ->assertUnauthorized();

    config()->set('spotlight.client.guards', ['web']);
    app()->register(TrackedEventServiceProvider::class, force: true);
    // Laravel fills the name lookup once, after boot; do it again for the re-added route.
    Route::getRoutes()->refreshNameLookups();

    $route = Route::getRoutes()->getByName('spotlight.track.store');

    expect($route)->not->toBeNull()
        ->and($route?->gatherMiddleware())->toContain('auth:web')
        ->and($route?->gatherMiddleware())->toContain('spotlight.correlate')
        ->and($route?->excludedMiddleware())->toContain('auth:api');

    $this->actingAs($user, 'web')
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])
        ->assertStatus(202);
});

it('keeps the API group auth when client.guards matches it', function (): void {
    $route = Route::getRoutes()->getByName('spotlight.track.store');

    expect($route?->gatherMiddleware())->toContain('auth:api')
        ->and($route?->excludedMiddleware())->toBe([]);
});

it('echoes a correlation id on /track', function (): void {
    $this->actingAs(Capture::user())
        ->postJson(route('spotlight.track.store'), ['event' => 'Product Viewed'])
        ->assertHeader('X-Correlation-Id');
});
