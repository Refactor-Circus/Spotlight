<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use Workbench\App\Models\User;

/*
 * GET {prefix}/events and GET {prefix}/events/{event} (criteria 18, 32):
 * wiring, filters and paging of the tracked events, as their resource.
 */

/**
 * A signed-in user who may read tracked events.
 */
function eventsReader(): User
{
    $user = Capture::user();

    FakePermissions::install()->grant($user, TrackedEventPolicy::VIEW);

    return $user;
}

it('lists tracked events newest first as resources', function (): void {
    $reader = eventsReader();
    $first = TrackedEventModel::factory()->forUser($reader)->create(['event' => 'Product Viewed']);
    $second = TrackedEventModel::factory()->forUser($reader)->create(['event' => 'Order Completed']);

    $this->actingAs($reader)->getJson(route('spotlight.events.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $second->uuid)
        ->assertJsonPath('data.1.id', $first->uuid)
        ->assertJsonPath('meta.per_page', 25);
});

it('exposes the uuid as id and never the bigint id', function (): void {
    $reader = eventsReader();
    $event = TrackedEventModel::factory()->forUser($reader)->create([
        'event' => 'Order Completed',
        'properties' => ['total' => 10],
        'context' => ['surface' => 'http', 'source' => 'client'],
        'occurred_at' => '2026-12-09 12:00:00',
    ]);

    $response = $this->actingAs($reader)->getJson(route('spotlight.events.show', ['event' => $event->uuid]))->assertOk();

    expect(array_keys((array) $response->json('data')))->toBe(['id', 'event', 'properties', 'user', 'context', 'occurred_at']);

    $response->assertExactJson(['data' => [
        'id' => $event->uuid,
        'event' => 'Order Completed',
        'properties' => ['total' => 10],
        'user' => ['type' => $reader->getMorphClass(), 'id' => (string) $reader->getKey()],
        'context' => ['surface' => 'http', 'source' => 'client'],
        'occurred_at' => Carbon::parse('2026-12-09 12:00:00')->toIso8601String(),
    ]]);

    expect($response->json('data.id'))->not->toBe($event->id);
});

it('shows empty properties and context as objects', function (): void {
    $reader = eventsReader();
    $event = TrackedEventModel::factory()->forUser($reader)->create(['properties' => [], 'context' => []]);

    $response = $this->actingAs($reader)->getJson(route('spotlight.events.show', ['event' => $event->uuid]))->assertOk();

    expect($response->getContent())->toContain('"properties":{}')->toContain('"context":{}');
});

it('answers 404 for an unknown event', function (): void {
    $this->actingAs(eventsReader())
        ->getJson(route('spotlight.events.show', ['event' => '0193a1b2-0000-7000-8000-000000000000']))
        ->assertNotFound();
});

it('filters by user, event, from and to', function (): void {
    $reader = eventsReader();
    $other = Capture::user();

    $match = TrackedEventModel::factory()->forUser($other)->create(['event' => 'Order Completed', 'occurred_at' => '2026-12-05 10:00:00']);
    TrackedEventModel::factory()->forUser($reader)->create(['event' => 'Order Completed', 'occurred_at' => '2026-12-05 10:00:00']);
    TrackedEventModel::factory()->forUser($other)->create(['event' => 'Product Viewed', 'occurred_at' => '2026-12-05 10:00:00']);
    TrackedEventModel::factory()->forUser($other)->create(['event' => 'Order Completed', 'occurred_at' => '2026-12-01 10:00:00']);
    TrackedEventModel::factory()->forUser($other)->create(['event' => 'Order Completed', 'occurred_at' => '2026-12-09 10:00:00']);

    $this->actingAs($reader)->getJson(route('spotlight.events.index', [
        'user' => (string) $other->getKey(),
        'event' => 'Order Completed',
        'from' => '2026-12-04',
        'to' => '2026-12-06',
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $match->uuid);
});

it('treats from and to as inclusive bounds', function (): void {
    $reader = eventsReader();
    TrackedEventModel::factory()->forUser($reader)->create(['occurred_at' => '2026-12-05 10:00:00']);

    $this->actingAs($reader)->getJson(route('spotlight.events.index', ['from' => '2026-12-05 10:00:00', 'to' => '2026-12-05 10:00:00']))
        ->assertJsonCount(1, 'data');
});

it('pages with a cursor', function (): void {
    $reader = eventsReader();
    $events = TrackedEventModel::factory()->forUser($reader)->count(3)->create();

    $page = $this->actingAs($reader)->getJson(route('spotlight.events.index', ['per_page' => 2]))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $cursor = $page->json('meta.next_cursor');

    expect($cursor)->toBeString();

    $this->actingAs($reader)->getJson(route('spotlight.events.index', ['per_page' => 2, 'cursor' => $cursor]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $events->first()?->uuid)
        ->assertJsonPath('meta.next_cursor', null);
});

it('caps per_page at 100', function (): void {
    $reader = eventsReader();

    $this->actingAs($reader)->getJson(route('spotlight.events.index', ['per_page' => 100]))->assertOk();

    $this->actingAs($reader)->getJson(route('spotlight.events.index', ['per_page' => 101]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
});

it('refuses a to before from with 422 on to', function (): void {
    $this->actingAs(eventsReader())
        ->getJson(route('spotlight.events.index', ['from' => '2026-12-06', 'to' => '2026-12-05']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to')
        ->assertJsonMissingValidationErrors('from');
});

it('accepts a to without a from, and a from without a to', function (): void {
    $reader = eventsReader();

    $this->actingAs($reader)->getJson(route('spotlight.events.index', ['to' => '2026-12-05']))->assertOk();
    $this->actingAs($reader)->getJson(route('spotlight.events.index', ['from' => '2026-12-05']))->assertOk();
});
