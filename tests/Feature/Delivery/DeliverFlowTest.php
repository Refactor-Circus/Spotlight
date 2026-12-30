<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RefactorCircus\Impex\Domains\Batch\Models\BatchItemModel;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Domains\Flow\Models\FlowOverrideModel;
use RefactorCircus\Impex\Domains\Run\Enums\RunStatus;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Impex\Domains\Run\Services\Engine;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Impex\Testing\Flows;
use RefactorCircus\Spotlight\Domains\Destination\Actions\SendTrackedEventPageAction;
use RefactorCircus\Spotlight\Domains\Destination\Flows\DeliverFlow;
use RefactorCircus\Spotlight\Domains\Destination\Flows\PageFlow;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\LogFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Services\PageBuilder;
use RefactorCircus\Spotlight\Domains\Destination\Transports\LogTransport;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Support\Reentrancy;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery\LoopingFormatter;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * The spotlight-deliver flow (criteria 12, 20, 21 and 26), started with
 * Impex::run() on the sync queue as Impex's own BatchTest does: a claimed
 * window `(cursor, upper]`, one batch item per page holding only id bounds,
 * one Impex message per page, sent from a run of its own, and a cursor that
 * moves only when every page has arrived.
 */

/**
 * Do the work a queued run would, page runs apart, as a worker does.
 */
function workRun(string $runId): RunModel
{
    return app(Engine::class)->driveToCompletion(RunModel::query()->findOrFail($runId), 5);
}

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

it('moves the cursor only once every page has arrived, woken by the last one', function (): void {
    Delivery::segment(['batch_size' => 1]);
    $events = Destinations::events(2);
    Carbon::setTestNow('2026-12-10 12:01:00');

    // Pausing the pages' flow holds them, as a queue that has not got to them.
    FlowOverrideModel::query()->create(['slug' => PageFlow::SLUG, 'enabled' => false]);
    app()->forgetScopedInstances();

    $run = Delivery::run('segment')->refresh();
    $messages = Destinations::ledger('segment');

    expect($run->status)->toBe(RunStatus::Waiting)
        ->and($messages)->toHaveCount(2)
        ->and(Delivery::sent())->toBe([])
        ->and(Delivery::position('segment'))->toBe(0);

    workRun((string) $messages[0]->started_run_id);

    expect(Delivery::sent())->toHaveCount(1)
        ->and($run->refresh()->status)->toBe(RunStatus::Waiting)
        ->and(Delivery::position('segment'))->toBe(0);

    workRun((string) $messages[1]->started_run_id);

    Flows::assertCompleted($run);
    expect(Delivery::sent())->toBe($events->pluck('uuid')->all())
        ->and(Delivery::position('segment'))->toBe($events->last()?->id);
});

it('retries a page on its own, sending the others once, and skips none', function (): void {
    config()->set('spotlight.delivery.tries', 3);
    Destinations::configure(['segment' => ['driver' => 'segment', 'write_key' => 'wk_delivery_test', 'batch_size' => 1]]);
    $events = Destinations::events(3);
    $attempts = [];
    Http::fake([Delivery::SEGMENT_URL => function (Request $request) use (&$attempts, $events): mixed {
        $uuid = $request->data()['batch'][0]['messageId'];
        $attempts[$uuid] = ($attempts[$uuid] ?? 0) + 1;

        return Http::response([], $uuid === $events[1]->uuid && $attempts[$uuid] < 3 ? 503 : 200);
    }]);
    Carbon::setTestNow('2026-12-10 12:01:00');

    Flows::assertCompleted(Delivery::run('segment'));

    expect($attempts)->toEqual([$events[0]->uuid => 1, $events[1]->uuid => 3, $events[2]->uuid => 1])
        ->and(Destinations::ledger('segment'))->toHaveCount(3)
        ->and(Delivery::position('segment'))->toBe($events[2]->id);
});

it('waits out a page that is still being retried, and fails only when it is given up', function (): void {
    config()->set('spotlight.delivery.tries', 2);
    config()->set('impex.outbound.retry.backoff', [3600]);
    $up = false;
    Delivery::segment(up: $up);
    Destinations::events(1);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Delivery::run('segment');

    // Look again after a minute: the page has a try left.
    Carbon::setTestNow('2026-12-10 12:03:00');
    $this->artisan('impex:tick');

    expect($run->refresh()->status)->toBe(RunStatus::Waiting)
        ->and(Delivery::sentPages())->toHaveCount(1);

    Carbon::setTestNow('2026-12-10 13:10:00');
    $this->artisan('impex:tick');

    // The page is given up now; the run finds out at its next look.
    Carbon::setTestNow('2026-12-10 13:30:00');
    $this->artisan('impex:tick');

    Flows::assertFailed($run, 'was not delivered');
    expect(Delivery::sentPages())->toHaveCount(2);
    expect(Delivery::position('segment'))->toBe(0);
});

it('hands a page over once when its batch item is run again', function (): void {
    Delivery::segment();
    $events = Destinations::events(2);
    $page = ['run_id' => Destinations::run(), 'destination' => 'segment', 'from_id' => $events[0]->id, 'to_id' => $events[1]->id];

    $first = app(SendTrackedEventPageAction::class)->execute($page);
    $again = app(SendTrackedEventPageAction::class)->execute($page);

    expect($again)->toBe($first)
        ->and(Delivery::sentPages())->toHaveCount(1);
});

it('keeps event data out of everything Impex stores, whatever the outcome and the body policy', function (bool $up): void {
    config()->set('spotlight.delivery.body_policy', 'all');
    config()->set('spotlight.delivery.tries', 1);
    Delivery::segment(up: $up);
    Destinations::events(1, ['properties' => ['coupon' => 'MARKER-7731'], 'user_id' => 'someone-9917']);
    Carbon::setTestNow('2026-12-10 12:01:00');

    $run = Delivery::run('segment');

    $up ? Flows::assertCompleted($run) : Flows::assertFailed($run);
    expect(Delivery::sent())->not->toBe([])
        ->and(Destinations::rawLedger())->not->toContain('MARKER-7731')
        ->and(Destinations::rawLedger())->not->toContain('someone-9917');
})->with(['arrived' => true, 'given up' => false]);

it('captures nothing a transport tracks while a page is sent from its own queued run', function (bool $throws): void {
    Capture::hostPackages();
    config()->set('spotlight.delivery.tries', 1);
    $user = Capture::user();
    $transport = new class($user, $throws) implements Transport
    {
        public int $sends = 0;

        public function __construct(private readonly Authenticatable $user, private readonly bool $throws) {}

        public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
        {
            return 'tracking://';
        }

        public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
        {
            $this->sends++;
            event(new ProductViewedEvent($this->user));
            Spotlight::track('Page Sent', [], $this->user);

            return $this->throws ? throw new RuntimeException('down') : TransportResult::sent();
        }
    };
    Impex::transports()->extend('tracking', fn (): Transport => $transport);
    Spotlight::extend('tracking', LogFormatter::class);
    Destinations::configure(['loop' => ['driver' => 'tracking']]);
    $events = Destinations::events(1);

    // Accepted on a queue that does nothing, so no guard is up when a worker
    // takes the page's run.
    Queue::fake();
    $receipt = Impex::send('spotlight.loop', PageBuilder::reference([$events[0]->id]));
    $before = Capture::rows();

    expect($transport->sends)->toBe(0)
        ->and(app(Reentrancy::class)->active())->toBeFalse();

    $run = workRun($receipt->runId);

    expect($transport->sends)->toBe(1)
        ->and($run->status)->toBe($throws ? RunStatus::Failed : RunStatus::Completed)
        ->and(Capture::rows())->toHaveCount(count($before))
        ->and(app(Reentrancy::class)->active())->toBeFalse();
})->with(['a transport that returns' => false, 'a transport that throws' => true]);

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
    config()->set('spotlight.delivery.tries', 1);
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
