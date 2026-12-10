<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use Workbench\App\Models\User;

/*
 * GET {prefix}/destinations (criterion 27): each destination's progress,
 * and never its config values.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-09 12:00:00');

    Destinations::configure([
        'segment' => [
            'driver' => 'segment',
            'events' => ['Order*', 'Product Viewed'],
            'schedule' => '*/5 * * * *',
            'batch_size' => 50,
            'write_key' => 'sk-destinations-secret',
            'regulations_token' => 'rt-destinations-secret',
            'workspace' => 'acme-workspace',
            'user_key' => 'email',
        ],
        'search' => [
            'driver' => 'elasticsearch',
            'index' => 'tracked-events-index',
            'connection' => 'analytics-connection',
        ],
    ]);
});

function destinationsReader(): User
{
    $user = Capture::user();

    FakePermissions::install()->grant($user, DestinationPolicy::VIEW);

    return $user;
}

/**
 * Tracked events stored the given number of seconds ago.
 */
function storedEvents(int $count, int $secondsAgo): void
{
    TrackedEventModel::factory()->count($count)->create(['created_at' => Carbon::now()->subSeconds($secondsAgo)]);
}

it('lists every destination with its filter, cursor, how far behind it is and its last run', function (): void {
    storedEvents(5, 120);
    // Not settled yet (delivery.settle_seconds is 30): not counted as behind.
    storedEvents(2, 5);

    $run = (new RunModel)->forceFill([
        'flow' => 'spotlight-deliver',
        'flow_class' => 'App\\Flows\\ExampleFlow',
        'status' => RunStatus::Completed,
        'trigger' => RunTrigger::Schedule,
        'input' => ['value' => []],
        'finished_at' => Carbon::parse('2026-12-09 11:59:00'),
    ]);
    $run->save();

    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => 2, 'last_run_id' => $run->getKey()]);

    $this->actingAs(destinationsReader())->getJson(route('spotlight.destinations.index'))
        ->assertOk()
        ->assertExactJson(['data' => [
            [
                'name' => 'segment',
                'driver' => 'segment',
                'events' => ['Order*', 'Product Viewed'],
                'cursor' => 2,
                'behind' => 3,
                'last_run' => [
                    'id' => (string) $run->getKey(),
                    'status' => 'completed',
                    'finished_at' => Carbon::parse('2026-12-09 11:59:00')->toIso8601String(),
                ],
            ],
            [
                'name' => 'search',
                'driver' => 'elasticsearch',
                'events' => ['*'],
                'cursor' => 0,
                'behind' => 5,
                'last_run' => null,
            ],
        ]]);
});

it('returns exactly the documented keys, and never a config value', function (): void {
    $response = $this->actingAs(destinationsReader())->getJson(route('spotlight.destinations.index'))->assertOk();

    foreach ((array) $response->json('data') as $destination) {
        expect(array_keys((array) $destination))->toBe(['name', 'driver', 'events', 'cursor', 'behind', 'last_run']);
    }

    foreach (['sk-destinations-secret', 'rt-destinations-secret', 'acme-workspace', 'tracked-events-index', 'analytics-connection', 'email', '*/5'] as $value) {
        expect($response->getContent())->not->toContain($value);
    }
});

it('is never behind by less than nothing', function (): void {
    storedEvents(1, 120);
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => 10]);

    $this->actingAs(destinationsReader())->getJson(route('spotlight.destinations.index'))
        ->assertJsonPath('data.0.behind', 0);
});

it('lists no destinations on a fresh install', function (): void {
    Destinations::configure([]);

    $this->actingAs(destinationsReader())->getJson(route('spotlight.destinations.index'))
        ->assertOk()
        ->assertExactJson(['data' => []]);
});
