<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use RefactorCircus\Spotlight\Domains\Destination\Actions\AdvanceCursorAction;
use RefactorCircus\Spotlight\Domains\Destination\Actions\ClaimWindowAction;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * The Impex actions a delivery run records (criterion 20): the claimed
 * window, and the cursor that only ever moves forward.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('claims the settled events after the cursor', function (): void {
    Delivery::segment();
    $events = Destinations::events(3);
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => $events[0]->id]);
    Carbon::setTestNow('2026-12-10 12:00:30');

    expect(app(ClaimWindowAction::class)->execute('segment'))
        ->toBe(['destination' => 'segment', 'from' => $events[0]->id, 'to' => $events[2]->id, 'window' => null]);
});

it('claims an empty window when nothing has settled', function (): void {
    Delivery::segment();
    Destinations::events(2);
    Carbon::setTestNow('2026-12-10 12:00:29');

    expect(app(ClaimWindowAction::class)->execute('segment'))
        ->toMatchArray(['from' => 0, 'to' => 0]);
});

it('caps the window at delivery.max_per_run after the cursor', function (): void {
    config()->set('spotlight.delivery.max_per_run', 2);
    Delivery::segment();
    $events = Destinations::events(5);
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => $events[0]->id]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    expect(app(ClaimWindowAction::class)->execute('segment'))
        ->toMatchArray(['from' => $events[0]->id, 'to' => $events[0]->id + 2]);
});

it('claims a replay window from the start, whatever the cursor', function (): void {
    Delivery::segment();
    $events = Destinations::events(2);
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => $events[1]->id]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    expect(app(ClaimWindowAction::class)->execute('segment', ['event' => 'Order Completed']))
        ->toBe(['destination' => 'segment', 'from' => 0, 'to' => $events[1]->id, 'window' => ['event' => 'Order Completed']]);
});

it('throws naming the destination when its driver is unknown', function (): void {
    Destinations::configure(['bad' => ['driver' => 'carrier-pigeon']]);

    expect(fn (): array => app(ClaimWindowAction::class)->execute('bad'))
        ->toThrow(UnknownDestinationException::class, '[bad]');
});

it('advances the cursor only forward', function (): void {
    $advance = app(AdvanceCursorAction::class);

    expect($advance->execute('segment', 5))->toBe(5)
        ->and($advance->execute('segment', 3))->toBe(5)
        ->and(Delivery::position('segment'))->toBe(5)
        ->and($advance->execute('segment', 9))->toBe(9)
        ->and(Delivery::position('segment'))->toBe(9);
});

it('keeps the last run id when it advances the cursor', function (): void {
    DestinationCursorModel::query()->create(['destination' => 'segment', 'position' => 1, 'last_run_id' => '01JFAKERUN0000000000000000']);

    app(AdvanceCursorAction::class)->execute('segment', 4);

    expect(DestinationCursorModel::query()->find('segment')?->only(['position', 'last_run_id']))
        ->toBe(['position' => 4, 'last_run_id' => '01JFAKERUN0000000000000000']);
});
