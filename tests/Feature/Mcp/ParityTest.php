<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Testing\StructuredSchema;
use RefactorCircus\Spotlight\Domains\Destination\Mcp\Tools\ListSpotlightDestinationsTool;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\ForgetSpotlightUserTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\ListSpotlightEventsTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\ShowSpotlightEventTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Mcp\Tools\TrackSpotlightEventTool;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use Workbench\App\Models\User;

/*
 * Criterion 33 (D-011): each MCP tool answers with its route's payload and
 * errors, under the same authorization. McpTools::call() also fails a test
 * whose answer leaves the tool's output schema.
 */

/**
 * The tool's answer: its structured content, or its error text.
 *
 * The answer is checked against the tool's output schema as a client
 * receives it, as JSON: an empty object is `{}` on the wire, which
 * McpTools' own check, reading the PHP value, would take for no object.
 *
 * @param  array<string, mixed>  $arguments
 * @return array{error: bool, data: array<string, mixed>, text: string}
 */
function spotlightTool(string $tool, array $arguments = []): array
{
    $response = McpTools::call(SpotlightServer::class, $tool, $arguments, checkSchema: false);

    /** @var array{result: array{structuredContent?: array<string, mixed>, content?: list<array{text?: string}>, isError?: bool}} $payload */
    $payload = (fn (): array => $this->response->toArray())->call($response);
    $result = $payload['result'];

    /** @var array<string, mixed> $data */
    $data = json_decode((string) json_encode($result['structuredContent'] ?? []), true);

    if (isset($result['structuredContent']) && ($result['isError'] ?? false) !== true) {
        /** @var array<string, mixed> $schema */
        $schema = app($tool)->toArray()['outputSchema'] ?? [];

        expect($schema)->not->toBe([])
            ->and(StructuredSchema::violations($schema, $data))->toBe([]);
    }

    return [
        'error' => ($result['isError'] ?? false) === true,
        'data' => $data,
        'text' => implode(' ', array_map(fn (array $content): string => (string) ($content['text'] ?? ''), $result['content'] ?? [])),
    ];
}

function grantedUser(string ...$permissions): User
{
    $user = Capture::user();
    $fake = FakePermissions::install();

    foreach ($permissions as $permission) {
        $fake->grant($user, $permission);
    }

    return $user;
}

it('offers the five Spotlight tools by their names', function (): void {
    $names = array_map(fn (string $tool): string => app($tool)->name(), SpotlightServer::TOOLS);

    expect($names)->toEqualCanonicalizing([
        'list-spotlight-events-tool',
        'show-spotlight-event-tool',
        'list-spotlight-destinations-tool',
        'track-spotlight-event-tool',
        'forget-spotlight-user-tool',
    ]);
});

it('lists events with the route data and its validation errors', function (): void {
    $this->actingAs(grantedUser(TrackedEventPolicy::VIEW));
    TrackedEventModel::factory()->count(3)->create();

    $http = $this->getJson(route('spotlight.events.index', ['per_page' => 2]))->assertOk();
    $mcp = spotlightTool(ListSpotlightEventsTool::class, ['per_page' => 2]);

    expect($mcp['error'])->toBeFalse()
        ->and($mcp['data']['data'])->toBe($http->json('data'))
        ->and($mcp['data']['meta']['next_cursor'])->toBe($http->json('meta.next_cursor'));

    $next = spotlightTool(ListSpotlightEventsTool::class, ['per_page' => 2, 'cursor' => $mcp['data']['meta']['next_cursor']]);

    expect($next['data']['data'])->toBe($this->getJson(route('spotlight.events.index', ['per_page' => 2, 'cursor' => $http->json('meta.next_cursor')]))->json('data'));

    $rejected = $this->getJson(route('spotlight.events.index', ['from' => '2026-12-06', 'to' => '2026-12-05']))->assertJsonValidationErrors('to');
    $error = spotlightTool(ListSpotlightEventsTool::class, ['from' => '2026-12-06', 'to' => '2026-12-05']);

    expect($error['error'])->toBeTrue()
        ->and($error['text'])->toContain((string) $rejected->json('errors.to.0'));
});

it('shows an event with the route data, and not found alike', function (): void {
    $this->actingAs(grantedUser(TrackedEventPolicy::VIEW));
    $event = TrackedEventModel::factory()->create(['properties' => ['total' => 3], 'context' => []]);

    $http = $this->getJson(route('spotlight.events.show', ['event' => $event->uuid]))->assertOk();
    $mcp = spotlightTool(ShowSpotlightEventTool::class, ['id' => $event->uuid]);

    expect($mcp['error'])->toBeFalse()
        ->and($mcp['data']['data'])->toBe($http->json('data'));

    $missing = (string) Str::uuid();

    $this->getJson(route('spotlight.events.show', ['event' => $missing]))->assertNotFound();

    expect(spotlightTool(ShowSpotlightEventTool::class, ['id' => $missing]))->toMatchArray(['error' => true, 'text' => 'Not found.']);

    $rejected = spotlightTool(ShowSpotlightEventTool::class, ['id' => 'not-a-uuid']);

    expect($rejected['error'])->toBeTrue()->and($rejected['text'])->toContain('id');
});

it('lists destinations with the route data', function (): void {
    Destinations::configure([
        'segment' => ['driver' => 'segment', 'events' => ['Order*'], 'write_key' => 'sk-mcp-secret'],
        'audit-log' => ['driver' => 'log', 'channel' => 'stack'],
    ]);
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => 4]);

    $this->actingAs(grantedUser(DestinationPolicy::VIEW));

    $http = $this->getJson(route('spotlight.destinations.index'))->assertOk();
    $mcp = spotlightTool(ListSpotlightDestinationsTool::class);

    expect($mcp['error'])->toBeFalse()
        ->and($mcp['data']['data'])->toBe($http->json('data'))
        ->and(json_encode($mcp['data']))->not->toContain('sk-mcp-secret');
});

it('tracks through the same action as /track, with the same allowlist and limits', function (): void {
    config()->set('spotlight.client.events', ['Product Viewed']);
    config()->set('spotlight.client.max_properties', 2);

    $user = Capture::user();
    $this->actingAs($user);
    $messageId = (string) Str::uuid();
    $body = ['event' => 'Product Viewed', 'properties' => ['sku' => 'A-1'], 'message_id' => $messageId];

    $http = $this->postJson(route('spotlight.track.store'), $body)->assertStatus(202);
    $mcp = spotlightTool(TrackSpotlightEventTool::class, $body);

    // One event: the tool's repeat of the message id found the route's.
    expect($mcp['error'])->toBeFalse()
        ->and($mcp['data']['data'])->toBe($http->json('data'))
        ->and(TrackedEventModel::query()->count())->toBe(1);

    foreach ([
        'event' => ['event' => 'Refund Issued'],
        'properties' => ['event' => 'Product Viewed', 'properties' => ['a' => 1, 'b' => 2, 'c' => 3]],
        'message_id' => ['event' => 'Product Viewed', 'message_id' => 'order-42'],
    ] as $field => $rejected) {
        $message = $this->postJson(route('spotlight.track.store'), $rejected)->assertJsonValidationErrors($field)->json("errors.{$field}.0");
        $error = spotlightTool(TrackSpotlightEventTool::class, $rejected);

        expect($error['error'])->toBeTrue()
            ->and($error['text'])->toContain((string) $message);
    }

    expect(TrackedEventModel::query()->count())->toBe(1);
});

it('stores a tool-tracked event as a client event from the mcp surface', function (): void {
    config()->set('spotlight.client.events', ['Product Viewed']);
    $this->actingAs(Capture::user());

    $mcp = spotlightTool(TrackSpotlightEventTool::class, ['event' => 'Product Viewed', 'properties' => ['password' => 'tool-secret']]);

    $row = TrackedEventModel::query()->sole();

    expect($mcp['data']['data']['id'])->toBe($row->uuid)
        ->and($row->context['source'])->toBe('client')
        ->and($row->context['surface'])->toBe('mcp')
        ->and(Capture::raw())->not->toContain('tool-secret');
});

it('applies the /track size limit and rate limit to the tool', function (): void {
    config()->set('spotlight.client.events', ['Product Viewed']);
    config()->set('spotlight.client.max_bytes', 200);
    config()->set('spotlight.client.rate_limit', ['attempts' => 1, 'decay_seconds' => 60]);
    $this->actingAs(Capture::user());

    $large = spotlightTool(TrackSpotlightEventTool::class, ['event' => 'Not Allowed', 'properties' => ['note' => str_repeat('x', 300)]]);

    expect($large['error'])->toBeTrue()->and($large['text'])->toContain('client.max_bytes');

    expect(spotlightTool(TrackSpotlightEventTool::class, ['event' => 'Product Viewed'])['error'])->toBeFalse();

    $limited = spotlightTool(TrackSpotlightEventTool::class, ['event' => 'Product Viewed']);

    expect($limited['error'])->toBeTrue()
        ->and($limited['text'])->toContain('Too many')
        ->and(TrackedEventModel::query()->count())->toBe(1);
});

it('forgets a user with the route data and its validation errors', function (): void {
    $this->actingAs(grantedUser(TrackedEventPolicy::FORGET));

    TrackedEventModel::factory()->count(2)->create(['user_type' => 'user', 'user_id' => '7']);
    $http = $this->postJson(route('spotlight.users.forget'), ['user_type' => 'user', 'user_id' => '7'])->assertOk();

    TrackedEventModel::factory()->count(2)->create(['user_type' => 'user', 'user_id' => '7']);
    $mcp = spotlightTool(ForgetSpotlightUserTool::class, ['user_type' => 'user', 'user_id' => '7']);

    expect($mcp['error'])->toBeFalse()
        ->and($mcp['data']['data'])->toBe($http->json('data'))
        ->and(TrackedEventModel::query()->count())->toBe(0);

    $message = $this->postJson(route('spotlight.users.forget'), ['user_id' => '7'])->assertJsonValidationErrors('user_type')->json('errors.user_type.0');
    $error = spotlightTool(ForgetSpotlightUserTool::class, ['user_id' => '7']);

    expect($error['error'])->toBeTrue()->and($error['text'])->toContain((string) $message);
});

it('refuses each guarded tool to a user without its permission, as the routes do', function (string $tool, Closure $arguments): void {
    $this->actingAs(Capture::user());

    expect(spotlightTool($tool, $arguments()))->toMatchArray(['error' => true, 'text' => 'Unauthorized.']);
})->with([
    'list events' => [ListSpotlightEventsTool::class, fn (): array => []],
    'show event' => [ShowSpotlightEventTool::class, fn (): array => ['id' => TrackedEventModel::factory()->create()->uuid]],
    'list destinations' => [ListSpotlightDestinationsTool::class, fn (): array => []],
    'forget a user' => [ForgetSpotlightUserTool::class, fn (): array => ['user_type' => 'user', 'user_id' => '7']],
]);

it('refuses tracking to a guest', function (): void {
    config()->set('spotlight.client.events', ['Product Viewed']);

    expect(spotlightTool(TrackSpotlightEventTool::class, ['event' => 'Product Viewed']))->toMatchArray(['error' => true, 'text' => 'Unauthorized.'])
        ->and(TrackedEventModel::query()->count())->toBe(0);
});
