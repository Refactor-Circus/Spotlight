<?php

declare(strict_types=1);

use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Logger as Monolog;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * The log driver (criteria 22 and 25): a page is written to the configured
 * log channel and recorded in Impex's ledger.
 */

beforeEach(function (): void {
    config()->set('logging.channels.spotlight-test', ['driver' => 'monolog', 'handler' => TestHandler::class]);

    Destinations::configure([
        'audit' => ['driver' => 'log', 'channel' => 'spotlight-test'],
    ]);
});

function spotlightLogHandler(): TestHandler
{
    $logger = Log::channel('spotlight-test');
    assert($logger instanceof Logger);

    $monolog = $logger->getLogger();
    assert($monolog instanceof Monolog);

    $handler = $monolog->getHandlers()[0];
    assert($handler instanceof TestHandler);

    return $handler;
}

it('writes the page to the configured log channel', function (): void {
    $events = Destinations::events(2, ['event' => 'Product Viewed']);

    $message = Destinations::send('audit', $events);

    $records = spotlightLogHandler()->getRecords();

    expect($message->sent_at)->not->toBeNull()
        ->and($records)->toHaveCount(1)
        ->and($records[0]->message)->toContain('spotlight.audit')
        ->and($records[0]->context['payload']['events'] ?? null)->toHaveCount(2)
        ->and(array_column($records[0]->context['payload']['events'], 'id'))->toBe($events->pluck('uuid')->all())
        ->and(array_column($records[0]->context['payload']['events'], 'event'))->toBe(['Product Viewed', 'Product Viewed']);
});

it('records each page in the ledger on its channel, linked to the run', function (): void {
    $run = Destinations::run();

    $message = Destinations::send('audit', Destinations::events(1), $run);
    $ledger = Destinations::ledger('audit');

    expect($ledger)->toHaveCount(1)
        ->and($ledger[0]->getKey())->toBe($message->getKey())
        ->and($ledger[0]->transport)->toBe('log')
        ->and($ledger[0]->endpoint)->toBe('log://spotlight-test')
        ->and($ledger[0]->run_id)->toBe($run);
});

it('records why the log could not be written, without the page Monolog quotes', function (): void {
    config()->set('spotlight.delivery.tries', 1);
    config()->set('logging.channels.spotlight-broken', ['driver' => 'single', 'path' => '/dev/null/spotlight.log']);
    Destinations::configure(['audit' => ['driver' => 'log', 'channel' => 'spotlight-broken']]);

    $message = Destinations::send('audit', Destinations::events(1, ['properties' => ['coupon' => 'MARKER-7731']]));

    expect($message->failed())->toBeTrue()
        ->and($message->error['message'])->not->toBe('')
        ->and(Destinations::rawLedger())->not->toContain('MARKER-7731');
});
