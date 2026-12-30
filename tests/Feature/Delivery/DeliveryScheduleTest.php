<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Testing\Flows;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Services\DeliverySchedule;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * The delivery schedule (criterion 20): one console Schedule entry per
 * destination on its own cron, each starting a spotlight-deliver run keyed
 * by the minute slot, and starting nothing while the destination's last run
 * is unfinished.
 */

beforeEach(function (): void {
    config()->set('queue.default', 'sync');
    Carbon::setTestNow('2026-12-10 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Spotlight's entries on the console schedule, by destination.
 *
 * @return array<string, Event>
 */
function spotlightScheduleEntries(): array
{
    app()->forgetInstance(Schedule::class);

    $entries = [];

    foreach (app(Schedule::class)->events() as $event) {
        $description = (string) $event->description;

        if (str_starts_with($description, 'spotlight:deliver:')) {
            $entries[substr($description, strlen('spotlight:deliver:'))] = $event;
        }
    }

    return $entries;
}

it('adds one schedule entry per destination, on its own cron', function (): void {
    Destinations::configure([
        'segment' => ['driver' => 'segment', 'write_key' => 'wk'],
        'search' => ['driver' => 'elasticsearch', 'index' => 'events', 'schedule' => '*/5 * * * *'],
    ]);

    $entries = spotlightScheduleEntries();

    expect(array_keys($entries))->toBe(['segment', 'search'])
        ->and($entries['segment']->expression)->toBe('* * * * *')
        ->and($entries['search']->expression)->toBe('*/5 * * * *');
});

it('adds no schedule entry when no destination is configured', function (): void {
    Destinations::configure([]);

    expect(spotlightScheduleEntries())->toBe([]);
});

it('starts a run keyed by the minute slot from the schedule entry', function (): void {
    Delivery::segment();
    $events = Destinations::events(2);
    Carbon::setTestNow('2026-12-10 12:01:30');

    spotlightScheduleEntries()['segment']->run(app());

    $run = RunModel::query()->where('flow', 'spotlight-deliver')->sole();

    Flows::assertCompleted($run);
    expect($run->flow)->toBe('spotlight-deliver')
        ->and($run->trigger)->toBe(RunTrigger::Schedule)
        ->and($run->idempotency_key)->toBe('spotlight.segment:2026-12-10T12:01')
        ->and(DestinationCursorModel::query()->find('segment')?->last_run_id)->toBe($run->getKey())
        ->and(Delivery::position('segment'))->toBe($events->last()?->id);
});

it('starts one run for two starts in the same minute', function (): void {
    Delivery::segment();
    Destinations::events(1);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $first = app(DeliverySchedule::class)->start('segment');

    Carbon::setTestNow('2026-12-10 12:01:59');
    $second = app(DeliverySchedule::class)->start('segment');

    expect($second?->getKey())->toBe($first?->getKey())
        ->and(RunModel::query()->where('flow', 'spotlight-deliver')->count())->toBe(1)
        ->and(Delivery::sentPages())->toHaveCount(1);
});

it('starts a new run the next minute after an empty completed one', function (): void {
    Delivery::segment();
    Carbon::setTestNow('2026-12-10 12:01:00');

    $empty = app(DeliverySchedule::class)->start('segment');

    Flows::assertCompleted($empty ?? throw new RuntimeException('No run started.'));

    $event = Destinations::events(1)->first();
    Carbon::setTestNow('2026-12-10 12:02:00');

    $next = app(DeliverySchedule::class)->start('segment');

    Flows::assertCompleted($next ?? throw new RuntimeException('No run started.'));
    expect($next->getKey())->not->toBe($empty->getKey())
        ->and(Delivery::sent())->toBe([$event?->uuid]);
});

it('starts a new run the next minute after a failed one', function (): void {
    config()->set('spotlight.delivery.tries', 1);
    $up = false;
    Delivery::segment(up: $up);
    $event = Destinations::events(1)->first();
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertFailed(app(DeliverySchedule::class)->start('segment') ?? throw new RuntimeException('No run started.'));

    $up = true;
    Carbon::setTestNow('2026-12-10 12:02:00');

    Flows::assertCompleted(app(DeliverySchedule::class)->start('segment') ?? throw new RuntimeException('No run started.'));
    expect(Delivery::position('segment'))->toBe($event?->id);
});

it('starts nothing while the last run is unfinished, until Impex ends it', function (): void {
    Delivery::segment();
    $stuck = RunModel::query()->findOrFail(Destinations::run());
    $stuck->update(['expires_at' => Carbon::parse('2026-12-10 12:05:00')]);
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => 0, 'last_run_id' => $stuck->getKey()]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    expect(app(DeliverySchedule::class)->start('segment'))->toBeNull()
        ->and(RunModel::query()->count())->toBe(1);

    // The run's deadline passes and Impex's sweep fails it.
    Flows::travelTo('2026-12-10 12:06:00');

    expect($stuck->refresh()->status)->toBe(RunStatus::Failed);

    Carbon::setTestNow('2026-12-10 12:07:00');
    $run = app(DeliverySchedule::class)->start('segment');

    expect($run)->not->toBeNull()
        ->and(RunModel::query()->count())->toBe(2)
        ->and(DestinationCursorModel::query()->find('segment')?->last_run_id)->toBe($run?->getKey());
});

it('skips a destination quietly while the flow is paused in Impex', function (): void {
    Delivery::segment();
    FlowOverrideModel::query()->create(['slug' => 'spotlight-deliver', 'enabled' => false]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    expect(app(DeliverySchedule::class)->start('segment'))->toBeNull()
        ->and(RunModel::query()->count())->toBe(0);
});
