<?php

declare(strict_types=1);

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Carbon;
use RefactorCircus\Impex\Domains\Batch\Models\BatchItemModel;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Impex\Testing\Flows;
use RefactorCircus\Spotlight\Domains\Destination\Flows\DeliverFlow;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Transports\LogTransport;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\Reentrancy;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery\LoopingFormatter;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * The spotlight-deliver flow (criteria 12, 20, 21 and 26), started with
 * Impex::run() on the sync queue as Impex's own BatchTest does: a claimed
 * window `(cursor, upper]`, one batch item per page holding only id bounds,
 * one Impex send per page, and a cursor that moves only when the batch
 * completes.
 */

beforeEach(function (): void {
    config()->set('queue.default', 'sync');
    Carbon::setTestNow('2026-12-10 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('is registered with Impex as spotlight-deliver', function (): void {
    expect(Impex::flows()->class('spotlight-deliver'))->toBe(DeliverFlow::class)
        ->and(DeliverFlow::SLUG)->toBe('spotlight-deliver');
});

it('advances the cursor when a run completes', function (): void {
    Delivery::segment();
    $events = Destinations::events(3);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::position('segment'))->toBe($events->last()?->id)
        ->and(Delivery::sent())->toBe($events->pluck('uuid')->all())
        ->and(Impex::result($run))->toMatchArray(['destination' => 'segment', 'from' => 0, 'to' => $events->last()?->id]);
});

it('leaves the cursor when a page fails, and the next run delivers it', function (): void {
    config()->set('spotlight.delivery.tries', 2);
    $up = false;
    Delivery::segment(up: $up);
    $events = Destinations::events(2);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $failed = Delivery::run('segment');

    Flows::assertFailed($failed);
    expect(Delivery::position('segment'))->toBe(0)
        // Impex retried the page up to delivery.tries.
        ->and(Delivery::sentPages())->toHaveCount(2);

    $up = true;
    Carbon::setTestNow('2026-12-10 12:02:00');

    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::position('segment'))->toBe($events->last()?->id)
        ->and(array_slice(Delivery::sentPages(), 2))->toBe([$events->pluck('uuid')->all()]);
});

it('leaves events inside the settle window for the next run', function (): void {
    Delivery::segment();
    $settled = Destinations::events(1)->first();
    Carbon::setTestNow('2026-12-10 12:00:20');
    $fresh = Destinations::events(1)->first();

    // At 12:00:40 only the first event is 30 seconds old.
    Carbon::setTestNow('2026-12-10 12:00:40');
    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe([$settled?->uuid])
        ->and(Delivery::position('segment'))->toBe($settled?->id);

    Carbon::setTestNow('2026-12-10 12:01:00');
    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe([$settled?->uuid, $fresh?->uuid])
        ->and(Delivery::position('segment'))->toBe($fresh?->id);
});

it('follows delivery.settle_seconds', function (): void {
    config()->set('spotlight.delivery.settle_seconds', 120);
    Delivery::segment();
    Destinations::events(1);

    Carbon::setTestNow('2026-12-10 12:01:00');
    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe([])
        ->and(Delivery::position('segment'))->toBe(0);
});

it('delivers at most delivery.max_per_run events a run', function (): void {
    config()->set('spotlight.delivery.max_per_run', 3);
    Delivery::segment();
    $events = Destinations::events(5);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe($events->take(3)->pluck('uuid')->all())
        ->and(Delivery::position('segment'))->toBe($events[2]->id);

    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe($events->pluck('uuid')->all())
        ->and(Delivery::position('segment'))->toBe($events[4]->id);
});

it('completes an empty window without sending anything', function (): void {
    Delivery::segment();
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe([])
        ->and(BatchItemModel::query()->count())->toBe(0)
        ->and(Delivery::position('segment'))->toBe(0)
        ->and(Impex::result($run))->toMatchArray(['from' => 0, 'to' => 0, 'pages' => 0]);
});

it('sends one page of up to batch_size events per batch item, holding only id bounds', function (): void {
    Delivery::segment(['batch_size' => 2]);
    $events = Destinations::events(5, ['properties' => ['coupon' => 'MARKER-7731']]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Flows::assertCompleted(Delivery::run('segment'));
    $items = BatchItemModel::query()->orderBy('item_key')->get();
    $ids = $events->pluck('id')->all();

    expect(Delivery::sentPages())->toBe([
        [$events[0]->uuid, $events[1]->uuid],
        [$events[2]->uuid, $events[3]->uuid],
        [$events[4]->uuid],
    ])
        ->and($items->pluck('item_key')->all())->toBe([
            "segment:{$ids[0]}-{$ids[1]}",
            "segment:{$ids[2]}-{$ids[3]}",
            "segment:{$ids[4]}-{$ids[4]}",
        ]);

    foreach ($items as $item) {
        $payload = (array) ($item->payload['value'] ?? []);
        $encoded = (string) json_encode($item->payload);

        expect(array_keys($payload))->toBe(['run_id', 'destination', 'from_id', 'to_id'])
            ->and($payload['run_id'])->toBe($run->getKey())
            ->and($encoded)->not->toContain('MARKER-7731')
            ->and($encoded)->not->toContain('Order Completed');

        foreach ($events as $event) {
            expect($encoded)->not->toContain($event->uuid);
        }
    }
});

it('links every page sent to its run in the ledger', function (): void {
    Delivery::segment(['batch_size' => 2]);
    Destinations::events(3);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Flows::assertCompleted(Delivery::run('segment'));
    $ledger = Destinations::ledger('segment');

    expect($ledger)->toHaveCount(2)
        ->and(array_map(fn ($message): ?string => $message->run_id, $ledger))->toBe([$run->getKey(), $run->getKey()]);
});

it('sends only the events the destination filter matches, and moves the cursor past the rest', function (array $filter, array $expected): void {
    Delivery::segment(['events' => $filter]);
    $events = collect([
        ...Destinations::events(1, ['event' => 'Order Completed']),
        ...Destinations::events(1, ['event' => 'Cart Viewed']),
        ...Destinations::events(1, ['event' => 'Order Refunded']),
        ...Destinations::events(1, ['event' => 'Cart Viewed']),
    ]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe($events->only($expected)->pluck('uuid')->values()->all())
        ->and(Delivery::position('segment'))->toBe($events->last()?->id);
})->with([
    'everything' => [['*'], [0, 1, 2, 3]],
    'an exact name' => [['Order Completed'], [0]],
    'a prefix' => [['Order*'], [0, 2]],
    'a non-match' => [['Refund Issued'], []],
]);

it('sends nothing to a destination whose filter is empty, and still moves its cursor', function (): void {
    Delivery::segment(['events' => []]);
    $events = Destinations::events(2);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(Delivery::run('segment'));

    expect(Delivery::sent())->toBe([])
        ->and(Delivery::position('segment'))->toBe($events->last()?->id);
});

it('never moves the cursor on a replay run', function (): void {
    Delivery::segment();
    $events = Destinations::events(2, ['event' => 'Order Completed']);
    $other = Destinations::events(1, ['event' => 'Cart Viewed']);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(Impex::run(DeliverFlow::SLUG, ['segment', ['event' => 'Order Completed']]));

    expect(Delivery::sent())->toBe($events->pluck('uuid')->all())
        ->and(Delivery::sent())->not->toContain($other->first()?->uuid)
        ->and(DestinationCursorModel::query()->find('segment'))->toBeNull();
});

it('delivers to a good destination beside one with an unknown driver', function (): void {
    Delivery::segment(others: ['bad' => ['driver' => 'carrier-pigeon']]);
    $events = Destinations::events(2);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $bad = Delivery::run('bad');
    $good = Delivery::run('segment');

    Flows::assertFailed($bad, '[bad]');
    Flows::assertCompleted($good);

    expect(Delivery::sent())->toBe($events->pluck('uuid')->all())
        ->and(Delivery::position('segment'))->toBe($events->last()?->id)
        ->and(Delivery::position('bad'))->toBe(0);
});

it('captures nothing a formatter tracks during delivery, and captures again after', function (bool $throws): void {
    Capture::hostPackages();
    Spotlight::extend('looping', LoopingFormatter::class);
    Impex::transports()->extend('looping', fn (Application $app): Transport => $app->make(LogTransport::class));
    Destinations::configure(['loop' => ['driver' => 'looping', 'throws' => $throws]]);

    $user = Capture::user();
    event(new ProductViewedEvent($user));
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Delivery::run('loop');

    $throws ? Flows::assertFailed($run) : Flows::assertCompleted($run);
    expect(Capture::rows())->toHaveCount(1)
        ->and(app(Reentrancy::class)->active())->toBeFalse();

    event(new ProductViewedEvent($user));
    Spotlight::track('Report Exported', [], $user);

    expect(Capture::rows())->toHaveCount(3);
})->with([
    'a formatter that returns' => false,
    'a formatter that throws' => true,
]);
