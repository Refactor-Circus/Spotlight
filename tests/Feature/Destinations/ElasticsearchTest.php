<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\Impex\Domains\Channel\Exceptions\ChannelUnavailableException;
use RefactorCircus\Impex\Domains\Message\Models\MessageModel;
use RefactorCircus\Spotlight\Database\Factories\TrackedEventFactory;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\RecordingStretchClient;
use RefactorCircus\Stretch\Domains\Connection\Contracts\ClientContract;
use RefactorCircus\Stretch\Exceptions\StretchException;

/*
 * The elasticsearch driver (criteria 22 and 24): one page is one Stretch
 * bulk() call of index operations into the configured index, each with the
 * event's uuid as `_id`, so a resent page overwrites rather than duplicates.
 */

beforeEach(function (): void {
    config()->set('spotlight.delivery.tries', 1);
    Destinations::configure([
        'search' => ['driver' => 'elasticsearch', 'index' => 'tracked-events'],
    ]);
});

function stretchClient(): RecordingStretchClient
{
    $client = app(ClientContract::class);

    assert($client instanceof RecordingStretchClient);

    return $client;
}

it('sends a page as one bulk call of index operations with the uuid as _id', function (): void {
    $user = Capture::user();
    $first = TrackedEventFactory::new()->forUser($user)->createOne([
        'event' => 'Order Completed',
        'properties' => ['order_id' => 'A-1'],
        'context' => ['surface' => 'api'],
        'occurred_at' => Carbon::parse('2026-12-09 14:49:01', 'UTC'),
    ]);
    $second = TrackedEventFactory::new()->forUser($user)->createOne(['event' => 'Product Viewed']);

    $message = Destinations::send('search', collect([$first, $second]));

    $calls = stretchClient()->calls('bulk');

    expect($message->sent_at)->not->toBeNull()
        ->and($calls)->toHaveCount(1);

    $params = $calls[0][0];

    expect($params['index'])->toBe('tracked-events')
        ->and($params['body'])->toHaveCount(4)
        ->and($params['body'][0])->toBe(['index' => ['_id' => $first->uuid]])
        ->and($params['body'][1])->toBe([
            'id' => $first->uuid,
            'event' => 'Order Completed',
            'userType' => $user->getMorphClass(),
            'userId' => (string) $user->getKey(),
            'properties' => ['order_id' => 'A-1'],
            'context' => ['surface' => 'api'],
            'timestamp' => '2026-12-09T14:49:01Z',
        ])
        ->and($params['body'][2])->toBe(['index' => ['_id' => $second->uuid]])
        ->and($params['body'][3]['event'])->toBe('Product Viewed');
});

it('records each page in the ledger on its channel, linked to the run', function (): void {
    $run = Destinations::run();

    $message = Destinations::send('search', Destinations::events(3), $run);
    $ledger = Destinations::ledger('search');

    expect($ledger)->toHaveCount(1)
        ->and($ledger[0]->getKey())->toBe($message->getKey())
        ->and($ledger[0]->transport)->toBe('elasticsearch')
        ->and($ledger[0]->endpoint)->toBe('elasticsearch://default/tracked-events/_bulk')
        ->and($ledger[0]->run_id)->toBe($run)
        ->and($ledger[0]->error)->toBeNull();
});

it('fails the message when Elasticsearch refuses a document', function (): void {
    stretchClient()->respond('bulk', ['errors' => true, 'items' => [
        ['index' => ['_id' => 'x', 'status' => 400, 'error' => ['type' => 'mapper_parsing_exception', 'reason' => "failed to parse field [properties.zip] of type [long]. Preview of field's value: 'MARKER-7731'", 'caused_by' => ['reason' => 'For input string: "MARKER-7731"']]]],
    ]]);

    $message = Destinations::send('search', Destinations::events(1));

    expect($message->failed())->toBeTrue()
        ->and(json_encode($message->error))->toContain('mapper_parsing_exception')
        ->and(json_encode($message->error))->toContain('properties.zip')
        ->and(Destinations::rawLedger())->not->toContain('MARKER-7731')
        ->and(Destinations::ledger('search'))->toHaveCount(1);
});

it('fails the message when the bulk call throws', function (): void {
    stretchClient()->respond('bulk', new StretchException('Bulk operation failed: No alive nodes found in your cluster'));

    $message = Destinations::send('search', Destinations::events(1));
    $ledger = Destinations::ledger('search');

    expect($message->failed())->toBeTrue()
        ->and($ledger)->toHaveCount(1)
        ->and($ledger[0]->error)->not->toBeNull();
});

it('records an answer by its status and types, never the request it quotes', function (): void {
    stretchClient()->respond('bulk', new StretchException('Bulk operation failed: 400 Bad Request: {"error":{"type":"illegal_argument_exception","reason":"near MARKER-7731"}}', 400));

    $message = Destinations::send('search', Destinations::events(1));

    expect($message->error['message'])->toBe('Elasticsearch answered 400 (illegal_argument_exception).')
        ->and(Destinations::rawLedger())->not->toContain('MARKER-7731');
});

it('never puts the connection userinfo in a ledger row or a reported exception', function (): void {
    Exceptions::fake();
    stretchClient()->respond('bulk', new StretchException('Bulk operation failed: could not reach https://elastic:Hunter2_Secret@es.internal:9200/_bulk'));

    $message = Destinations::send('search', Destinations::events(1));

    expect(json_encode($message->error))->not->toContain('Hunter2_Secret')
        ->and(Destinations::rawLedger())->not->toContain('Hunter2_Secret');
    Exceptions::assertNotReported(fn (Throwable $e): bool => str_contains($e->getMessage(), 'Hunter2_Secret'));
});

it('makes no bulk call for an empty page', function (): void {
    $message = Destinations::send('search', collect());

    expect($message->sent_at)->not->toBeNull()
        ->and(stretchClient()->calls('bulk'))->toBe([])
        ->and(Destinations::ledger('search'))->toHaveCount(1);
});

it('refuses a channel with no index', function (): void {
    Destinations::configure(['search' => ['driver' => 'elasticsearch']]);

    expect(fn (): MessageModel => Destinations::send('search', Destinations::events(1)))
        ->toThrow(ChannelUnavailableException::class);
});
