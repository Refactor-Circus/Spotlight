<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use RefactorCircus\Spotlight\Database\Factories\TrackedEventFactory;
use RefactorCircus\Spotlight\Domains\Destination\Exceptions\EventTooLargeException;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\SegmentFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * The segment driver (criteria 22 and 23): one page is POSTed to Segment's
 * /v1/batch with basic auth from the write key, split under 500 KB a
 * request, skipping events over 32 KB; anything but a 2xx is a failed
 * result with its status, and every page is one ledger message.
 */

const SEGMENT_WRITE_KEY = 'wk_live_Zebra_7f3c9a1e';

const SEGMENT_URL = 'https://api.segment.io/v1/batch';

beforeEach(function (): void {
    config()->set('spotlight.delivery.tries', 1);
    Destinations::configure([
        'segment' => ['driver' => 'segment', 'write_key' => SEGMENT_WRITE_KEY],
    ]);
});

/**
 * @return list<array<string, mixed>>
 */
function segmentBatch(Request $request): array
{
    $batch = $request->data()['batch'] ?? [];

    return is_array($batch) ? array_values($batch) : [];
}

it('posts a page to /v1/batch with basic auth from the write key', function (): void {
    Http::fake([SEGMENT_URL => Http::response(['success' => true])]);

    $message = Destinations::send('segment', Destinations::events(2));

    expect($message->sent_at)->not->toBeNull()
        ->and($message->status_code)->toBe(200);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === SEGMENT_URL
        && $request->hasHeader('Authorization', 'Basic '.base64_encode(SEGMENT_WRITE_KEY.':'))
        && count(segmentBatch($request)) === 2);
});

it('sends each event as a track call with its uuid as messageId', function (): void {
    Http::fake([SEGMENT_URL => Http::response(['success' => true])]);
    $user = Capture::user();
    $event = TrackedEventFactory::new()->forUser($user)->createOne([
        'event' => 'Order Completed',
        'properties' => ['order_id' => 'A-1001', 'total' => 25.5],
        'context' => ['surface' => 'api', 'correlation_id' => 'c-1'],
        'occurred_at' => Carbon::parse('2026-12-09 14:49:01', 'UTC'),
    ]);

    Destinations::send('segment', collect([$event]));

    Http::assertSent(fn (Request $request): bool => segmentBatch($request) === [[
        'type' => 'track',
        'messageId' => $event->uuid,
        'userId' => (string) $user->getKey(),
        'event' => 'Order Completed',
        'properties' => ['order_id' => 'A-1001', 'total' => 25.5],
        'context' => ['surface' => 'api', 'correlation_id' => 'c-1'],
        'timestamp' => '2026-12-09T14:49:01Z',
    ]]);
});

it('sends empty properties and context as JSON objects', function (): void {
    $message = app(DestinationRegistry::class)->resolve('segment')
        ->format(Destinations::events(1, ['properties' => [], 'context' => []]));

    expect((string) $message->body)->toContain('"properties":{}')
        ->and((string) $message->body)->toContain('"context":{}');
});

it('sends the configured user_key as userId', function (): void {
    Http::fake([SEGMENT_URL => Http::response(['success' => true])]);
    Destinations::configure([
        'segment' => ['driver' => 'segment', 'write_key' => SEGMENT_WRITE_KEY, 'user_key' => 'email'],
    ]);
    $user = Capture::user();

    Destinations::send('segment', collect([TrackedEventFactory::new()->forUser($user)->createOne()]));

    Http::assertSent(fn (Request $request): bool => (segmentBatch($request)[0]['userId'] ?? null) === $user->email);
});

it('splits a page so every request stays under 500 KB, in one ledger message', function (): void {
    Http::fake([SEGMENT_URL => Http::response(['success' => true])]);
    $events = Destinations::events(40, ['properties' => ['blob' => str_repeat('x', 25_000)]]);

    $message = Destinations::send('segment', $events);

    $sent = Http::recorded();
    $ids = [];

    foreach ($sent as [$request]) {
        expect(strlen($request->body()))->toBeLessThanOrEqual(SegmentFormatter::REQUEST_BYTES);
        $ids = [...$ids, ...array_column(segmentBatch($request), 'messageId')];
    }

    expect($message->sent_at)->not->toBeNull()
        ->and(count($sent))->toBeGreaterThan(1)
        ->and($ids)->toBe($events->pluck('uuid')->all())
        ->and(Destinations::ledger('segment'))->toHaveCount(1);
});

it('skips and reports an event over 32 KB without failing its page', function (): void {
    Exceptions::fake();
    Http::fake([SEGMENT_URL => Http::response(['success' => true])]);
    $small = Destinations::events(1);
    $large = Destinations::events(1, ['properties' => ['blob' => str_repeat('x', 40_000)]]);

    $message = Destinations::send('segment', $small->merge($large));

    expect($message->sent_at)->not->toBeNull();
    Http::assertSent(fn (Request $request): bool => array_column(segmentBatch($request), 'messageId') === [$small[0]->uuid]);
    Exceptions::assertReported(fn (EventTooLargeException $e): bool => $e->uuid === $large[0]->uuid
        && $e->destination === 'segment'
        && $e->bytes > SegmentFormatter::EVENT_BYTES);
});

it('sends nothing when every event of a page was skipped, and still records the page', function (): void {
    Exceptions::fake();

    $message = Destinations::send('segment', Destinations::events(1, ['properties' => ['blob' => str_repeat('x', 40_000)]]));

    expect($message->sent_at)->not->toBeNull()
        ->and(Destinations::ledger('segment'))->toHaveCount(1);
    Http::assertNothingSent();
});

it('fails the message with the status code for any non-2xx answer', function (int $status): void {
    Http::fake([SEGMENT_URL => Http::response(['error' => 'nope'], $status)]);

    $message = Destinations::send('segment', Destinations::events(1));
    $ledger = Destinations::ledger('segment');

    expect($message->failed())->toBeTrue()
        ->and($message->status_code)->toBe($status)
        ->and($ledger)->toHaveCount(1)
        ->and($ledger[0]->status_code)->toBe($status)
        ->and($ledger[0]->error)->not->toBeNull();
})->with([
    'rate limited' => 429,
    'server error' => 500,
    'unavailable' => 503,
    'bad request' => 400,
]);

it('stops at the first failed request of a split page', function (): void {
    Http::fakeSequence(SEGMENT_URL)->push(['success' => true])->push(['error' => 'busy'], 503)->push(['success' => true]);
    $events = Destinations::events(60, ['properties' => ['blob' => str_repeat('x', 25_000)]]);

    $message = Destinations::send('segment', $events);

    expect($message->failed())->toBeTrue()
        ->and($message->status_code)->toBe(503)
        ->and(Http::recorded())->toHaveCount(2)
        ->and(Destinations::ledger('segment'))->toHaveCount(1);
});

it('records each page in the ledger on its channel, linked to the run', function (): void {
    Http::fake([SEGMENT_URL => Http::response(['success' => true])]);
    $run = Destinations::run();

    $message = Destinations::send('segment', Destinations::events(3), $run);
    $ledger = Destinations::ledger('segment');

    expect($ledger)->toHaveCount(1)
        ->and($ledger[0]->getKey())->toBe($message->getKey())
        ->and($ledger[0]->transport)->toBe('segment')
        ->and($ledger[0]->endpoint)->toBe(SEGMENT_URL)
        ->and($ledger[0]->run_id)->toBe($run);
});

it('fails the page when the channel has no write key', function (): void {
    Destinations::configure(['segment' => ['driver' => 'segment']]);

    $message = Destinations::send('segment', Destinations::events(1));

    expect($message->failed())->toBeTrue()
        ->and(Destinations::ledger('segment'))->toHaveCount(1);
    Http::assertNothingSent();
});

it('never records a secret, wherever Segment or the client quotes one', function (string $policy): void {
    config()->set('spotlight.delivery.body_policy', $policy);
    config()->set('spotlight.delivery.tries', 2);
    $token = 'rt_live_Quagga_55d0';
    Destinations::configure(['segment' => [
        'driver' => 'segment', 'write_key' => SEGMENT_WRITE_KEY, 'regulations_token' => $token, 'workspace' => 'acme',
    ]]);
    $quoting = 'bad key '.SEGMENT_WRITE_KEY.', sent Basic '.base64_encode(SEGMENT_WRITE_KEY.':').' and Bearer '.$token;
    Http::fakeSequence(SEGMENT_URL)->push($quoting, 503)->push($quoting, 200);

    $message = Destinations::send('segment', Destinations::events(1));
    $raw = Destinations::rawLedger();

    expect($message->sent_at)->not->toBeNull()
        // The first attempt's error is kept on the run's step.
        ->and($raw)->toContain('Segment answered 503.')
        ->and($raw)->not->toContain(SEGMENT_WRITE_KEY)
        ->and($raw)->not->toContain(base64_encode(SEGMENT_WRITE_KEY.':'))
        ->and($raw)->not->toContain($token)
        ->and($message->response_preview)->toBe($policy === 'all' ? 'bad key [redacted], sent Basic [redacted] and Bearer [redacted]' : null);
})->with(['all', 'failures']);

it('does not send again a page Segment refused as it is', function (): void {
    config()->set('spotlight.delivery.tries', 3);
    Destinations::configure(['segment' => ['driver' => 'segment', 'write_key' => SEGMENT_WRITE_KEY]]);
    Http::fake([SEGMENT_URL => Http::response(['error' => 'malformed'], 400)]);

    expect(Destinations::send('segment', Destinations::events(1))->failed())->toBeTrue();
    Http::assertSentCount(1);
});

it('never puts the write key in a ledger row or a reported exception', function (): void {
    Exceptions::fake();
    Http::fake([SEGMENT_URL => fn (): never => throw new ConnectionException(
        'cURL error 28 for https://'.SEGMENT_WRITE_KEY.':@api.segment.io/v1/batch (Authorization: Basic '.base64_encode(SEGMENT_WRITE_KEY.':').') key '.SEGMENT_WRITE_KEY,
    )]);

    $failed = Destinations::send('segment', Destinations::events(1));

    $ledger = Destinations::rawLedger();

    expect($failed->failed())->toBeTrue()
        ->and(json_encode($failed->error))->not->toContain(SEGMENT_WRITE_KEY)
        ->and($ledger)->not->toContain(SEGMENT_WRITE_KEY)
        ->and($ledger)->not->toContain(base64_encode(SEGMENT_WRITE_KEY.':'))
        ->and($ledger)->not->toContain(base64_encode(SEGMENT_WRITE_KEY))
        ->and($ledger)->toContain('[redacted]@api.segment.io');
    Exceptions::assertNotReported(fn (Throwable $e): bool => str_contains($e->getMessage(), SEGMENT_WRITE_KEY));
});
