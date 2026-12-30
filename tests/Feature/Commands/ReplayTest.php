<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Impex\Domains\Run\Enums\RunTrigger;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Testing\Flows;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ReplayDestinationAction;
use RefactorCircus\Spotlight\Domains\Destination\Data\ReplayDestinationData;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayedActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayingActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Support\Tables;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * spotlight:replay (criteria 26 and 28): a spotlight-deliver run in replay
 * mode over a filtered window, which never moves the live cursor. Behaviour
 * is tested at ReplayDestinationAction; the command tests its wiring.
 */

beforeEach(function (): void {
    config()->set('queue.default', 'sync');
    Carbon::setTestNow('2026-12-10 12:00:00');
});

afterEach(function (): void {
    Str::createUlidsNormally();
    Carbon::setTestNow();
});

function replay(array $input): RunModel
{
    return app(ReplayDestinationAction::class)->execute(ReplayDestinationData::from($input));
}

it('starts a replay run of spotlight-deliver that sends the stored events', function (): void {
    Delivery::segment();
    $events = Destinations::events(3);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Flows::assertCompleted(replay(['destination' => 'segment']));

    expect($run->flow)->toBe('spotlight-deliver')
        ->and($run->trigger)->toBe(RunTrigger::Code)
        ->and(Delivery::sent())->toBe($events->pluck('uuid')->all());
});

it('filters the replay by since, until, event and user', function (array $filter, array $expected): void {
    Delivery::segment();
    $events = collect([
        Destinations::events(1, ['event' => 'Order Completed', 'user_id' => '7', 'occurred_at' => Carbon::parse('2026-12-01 09:00:00')])->first(),
        Destinations::events(1, ['event' => 'Order Refunded', 'user_id' => '7', 'occurred_at' => Carbon::parse('2026-12-03 09:00:00')])->first(),
        Destinations::events(1, ['event' => 'Cart Viewed', 'user_id' => '8', 'occurred_at' => Carbon::parse('2026-12-05 09:00:00')])->first(),
        Destinations::events(1, ['event' => 'Order Completed', 'user_id' => '8', 'occurred_at' => Carbon::parse('2026-12-07 09:00:00')])->first(),
    ]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(replay(['destination' => 'segment', ...$filter]));

    expect(Delivery::sent())->toBe(array_map(fn (int $index): string => (string) $events[$index]?->uuid, $expected));
})->with([
    'no filter' => [[], [0, 1, 2, 3]],
    'since' => [['since' => '2026-12-03'], [1, 2, 3]],
    'until' => [['until' => '2026-12-04'], [0, 1]],
    'since and until' => [['since' => '2026-12-02', 'until' => '2026-12-06'], [1, 2]],
    'an exact event' => [['event' => 'Order Completed'], [0, 3]],
    'an event prefix' => [['event' => 'Order*'], [0, 1, 3]],
    'a user' => [['user' => '8'], [2, 3]],
    'all four' => [['since' => '2026-12-02', 'until' => '2026-12-08', 'event' => 'Order*', 'user' => '8'], [3]],
]);

it('never moves the live cursor', function (): void {
    Delivery::segment();
    $events = Destinations::events(3);
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => $events[0]->id]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(replay(['destination' => 'segment']));

    // The replay reads from the start, whatever the cursor says.
    expect(Delivery::sent())->toBe($events->pluck('uuid')->all())
        ->and(Delivery::position('segment'))->toBe($events[0]->id);
});

it('refuses an unknown destination before starting a run', function (string $destination): void {
    Delivery::segment(others: ['bad' => ['driver' => 'carrier-pigeon']]);

    expect(fn (): RunModel => replay(['destination' => $destination]))
        ->toThrow(UnknownDestinationException::class, "[{$destination}]");

    expect(RunModel::query()->count())->toBe(0);
})->with(['not configured' => 'nowhere', 'an unknown driver' => 'bad']);

it('validates the filter', function (array $input, string $field): void {
    expect(fn (): ReplayDestinationData => ReplayDestinationData::from(['destination' => 'segment', ...$input]))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey($field));
})->with([
    'a since that is no date' => [['since' => 'whenever'], 'since'],
    'an until before since' => [['since' => '2026-12-05', 'until' => '2026-12-01'], 'until'],
    'no destination' => [['destination' => ''], 'destination'],
]);

it('reads the window in bounded chunks', function (): void {
    $this->withoutAuditing();
    Delivery::segment(['batch_size' => 2]);
    $events = Destinations::events(5);
    Carbon::setTestNow('2026-12-10 12:01:00');
    $table = Tables::name('tracked_events');
    $selects = [];

    DB::listen(function (QueryExecuted $query) use ($table, &$selects): void {
        if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, $table)) {
            $selects[] = strtolower($query->sql);
        }
    });

    Flows::assertCompleted(replay(['destination' => 'segment']));

    $limited = array_filter($selects, fn (string $sql): bool => str_contains($sql, ' limit '));
    $unbounded = array_filter($selects, fn (string $sql): bool => ! str_contains($sql, ' limit ') && ! str_contains($sql, 'max('));

    expect(Delivery::sentPages())->toHaveCount(3)
        ->and(Delivery::sent())->toBe($events->pluck('uuid')->all())
        ->and(count($limited))->toBeGreaterThan(2)
        ->and($unbounded)->toBe([]);
});

it('dispatches the replaying and replayed action events', function (): void {
    Delivery::segment();
    Event::fake([DestinationReplayingActionEvent::class, DestinationReplayedActionEvent::class]);

    $run = replay(['destination' => 'segment', 'event' => 'Order*']);

    Event::assertDispatched(DestinationReplayingActionEvent::class, fn (DestinationReplayingActionEvent $event): bool => $event->data->destination === 'segment' && $event->data->event === 'Order*');
    Event::assertDispatched(DestinationReplayedActionEvent::class, fn (DestinationReplayedActionEvent $event): bool => $event->run->is($run));
});

it('fires no replayed event when the destination is unknown', function (): void {
    Event::fake([DestinationReplayingActionEvent::class, DestinationReplayedActionEvent::class]);

    expect(fn (): RunModel => replay(['destination' => 'nowhere']))->toThrow(UnknownDestinationException::class);

    Event::assertDispatched(DestinationReplayingActionEvent::class);
    Event::assertNotDispatched(DestinationReplayedActionEvent::class);
});

describe('the command', function (): void {
    it('starts a replay run and prints its id', function (): void {
        Delivery::segment();
        $events = Destinations::events(2);
        Carbon::setTestNow('2026-12-10 12:01:00');
        // The run's id is the next ulid made, lowercased as HasUlids stores it.
        $ulid = strtolower((string) Str::ulid());
        Str::createUlidsUsingSequence([$ulid]);

        $this->artisan('spotlight:replay', ['destination' => 'segment'])
            ->expectsOutputToContain($ulid)
            ->assertSuccessful()
            ->run();

        $run = Flows::assertCompleted(RunModel::query()->where('flow', 'spotlight-deliver')->sole());

        expect($run->getKey())->toBe($ulid)
            ->and($run->trigger)->toBe(RunTrigger::Command)
            ->and(Delivery::sent())->toBe($events->pluck('uuid')->all());
    });

    it('passes its options to the replay filter', function (): void {
        Delivery::segment();
        Destinations::events(1, ['event' => 'Order Completed', 'user_id' => '7', 'occurred_at' => Carbon::parse('2026-12-01 09:00:00')]);
        $match = Destinations::events(1, ['event' => 'Order Completed', 'user_id' => '8', 'occurred_at' => Carbon::parse('2026-12-03 09:00:00')])->first();
        Destinations::events(1, ['event' => 'Cart Viewed', 'user_id' => '8', 'occurred_at' => Carbon::parse('2026-12-03 10:00:00')]);
        Destinations::events(1, ['event' => 'Order Completed', 'user_id' => '8', 'occurred_at' => Carbon::parse('2026-12-08 09:00:00')]);
        Carbon::setTestNow('2026-12-10 12:01:00');

        $this->artisan('spotlight:replay', [
            'destination' => 'segment',
            '--since' => '2026-12-02',
            '--until' => '2026-12-05',
            '--event' => 'Order*',
            '--user' => '8',
        ])->assertSuccessful()->run();

        expect(Delivery::sent())->toBe([$match?->uuid]);
    });

    it('refuses an unknown destination before starting a run', function (): void {
        Delivery::segment(others: ['bad' => ['driver' => 'carrier-pigeon']]);

        $this->artisan('spotlight:replay', ['destination' => 'bad'])
            ->expectsOutputToContain('[bad]')
            ->assertFailed()
            ->run();

        expect(RunModel::query()->count())->toBe(0);
    });

    it('reports an invalid option and starts nothing', function (): void {
        Delivery::segment();

        $this->artisan('spotlight:replay', ['destination' => 'segment', '--since' => 'whenever'])
            ->expectsOutputToContain('since')
            ->assertFailed()
            ->run();

        expect(RunModel::query()->count())->toBe(0);
    });
});
