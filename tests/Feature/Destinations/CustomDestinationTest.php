<?php

declare(strict_types=1);

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Transports\HttpTransport;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\ElasticsearchFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\LogFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Formatters\SegmentFormatter;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Exceptions\SpotlightException;
use RefactorCircus\Spotlight\Exceptions\UnknownDestinationException;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations\WebhookFormatter;

/*
 * Custom destinations and unknown drivers (criterion 26): a formatter
 * registered with extend() pairs with a transport registered with Impex; an
 * unknown driver throws only when the destination is resolved.
 */

it('resolves the bundled drivers to their formatters', function (string $driver, string $formatter): void {
    Destinations::configure(['main' => ['driver' => $driver, 'index' => 'events']]);

    expect(app(DestinationRegistry::class)->resolve('main'))->toBeInstanceOf($formatter);
})->with([
    'segment' => ['segment', SegmentFormatter::class],
    'elasticsearch' => ['elasticsearch', ElasticsearchFormatter::class],
    'log' => ['log', LogFormatter::class],
]);

it('formats and sends through a custom formatter and an Impex transport of the same name', function (): void {
    Http::fake(['hooks.test/*' => Http::response(['ok' => true])]);

    app(DestinationRegistry::class)->extend('webhook', WebhookFormatter::class);
    Impex::transports()->extend('webhook', fn (Application $app): Transport => $app->make(HttpTransport::class));

    Destinations::configure([
        'hooks' => ['driver' => 'webhook', 'url' => 'https://hooks.test/spotlight', 'flavour' => 'mint'],
    ]);

    $formatter = app(DestinationRegistry::class)->resolve('hooks');
    $message = Destinations::send('hooks', Destinations::events(2, ['event' => 'Cart Viewed']));

    expect($formatter)->toBeInstanceOf(WebhookFormatter::class)
        ->and($formatter instanceof WebhookFormatter ? $formatter->destination : null)->toBe('hooks')
        ->and($formatter instanceof WebhookFormatter ? $formatter->options : null)->toBe(['url' => 'https://hooks.test/spotlight', 'flavour' => 'mint'])
        ->and($message->sent_at)->not->toBeNull()
        ->and(Destinations::ledger('hooks'))->toHaveCount(1);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://hooks.test/spotlight'
        && $request->data() === ['destination' => 'hooks', 'events' => ['Cart Viewed', 'Cart Viewed']]);
});

it('boots with an unknown driver without throwing', function (): void {
    Destinations::configure([
        'good' => ['driver' => 'log'],
        'bad' => ['driver' => 'carrier-pigeon'],
    ]);

    expect(app(DestinationRegistry::class)->names())->toBe(['good', 'bad'])
        ->and(Impex::channels()->get('spotlight.bad')->transport)->toBe('carrier-pigeon');
});

it('throws naming the destination when one with an unknown driver is resolved', function (): void {
    Destinations::configure(['bad' => ['driver' => 'carrier-pigeon']]);

    try {
        app(DestinationRegistry::class)->resolve('bad');
        $this->fail('An unknown driver resolved.');
    } catch (UnknownDestinationException $e) {
        expect($e)->toBeInstanceOf(SpotlightException::class)
            ->and($e->destination)->toBe('bad')
            ->and($e->driver)->toBe('carrier-pigeon')
            ->and($e->getMessage())->toContain('[bad]')
            ->and($e->getMessage())->toContain('[carrier-pigeon]');
    }
});

it('throws when a destination that is not configured is resolved', function (): void {
    Destinations::configure([]);

    expect(fn (): Destination => app(DestinationRegistry::class)->resolve('nowhere'))
        ->toThrow(UnknownDestinationException::class, 'Spotlight has no destination [nowhere].');
});

it('throws when a destination names no driver', function (): void {
    Destinations::configure(['blank' => ['events' => ['*']]]);

    expect(fn (): Destination => app(DestinationRegistry::class)->resolve('blank'))
        ->toThrow(UnknownDestinationException::class);
});

it('throws when a registered formatter is not a Destination', function (): void {
    app(DestinationRegistry::class)->extend('broken', stdClass::class);
    Destinations::configure(['broken' => ['driver' => 'broken']]);

    expect(fn (): Destination => app(DestinationRegistry::class)->resolve('broken'))
        ->toThrow(UnknownDestinationException::class);
});

it('keeps recording while a destination has an unknown driver', function (): void {
    Destinations::configure([
        'good' => ['driver' => 'log'],
        'bad' => ['driver' => 'carrier-pigeon'],
    ]);

    Spotlight::track('Report Exported', [], Capture::user());

    expect(Capture::rows())->toHaveCount(1);
});

it('keeps extend() registrations when the domain boots again', function (): void {
    app(DestinationRegistry::class)->extend('webhook', WebhookFormatter::class);

    Destinations::configure(['hooks' => ['driver' => 'webhook']]);

    expect(app(DestinationRegistry::class)->resolve('hooks'))->toBeInstanceOf(WebhookFormatter::class);
});
