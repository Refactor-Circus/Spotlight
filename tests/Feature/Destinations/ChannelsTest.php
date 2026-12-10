<?php

declare(strict_types=1);

use RefactorCircus\Impex\Domains\Channel\Enums\BodyPolicy;
use RefactorCircus\Impex\Domains\Channel\Enums\ChannelStatus;
use RefactorCircus\Impex\Domains\Channel\Models\ChannelModel;
use RefactorCircus\Impex\Domains\Channel\Services\TransportManager;
use RefactorCircus\Impex\Domains\Message\Enums\Direction;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\DestinationsContract;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Domains\Destination\Transports\ElasticsearchTransport;
use RefactorCircus\Spotlight\Domains\Destination\Transports\LogTransport;
use RefactorCircus\Spotlight\Domains\Destination\Transports\SegmentTransport;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * Each destination is an Impex outbound channel `spotlight.{name}`
 * (criterion 19), whose transport is the one Spotlight registers with Impex
 * for the destination's driver.
 */

beforeEach(function (): void {
    Destinations::configure([
        'segment' => [
            'driver' => 'segment',
            'events' => ['*'],
            'schedule' => '*/5 * * * *',
            'batch_size' => 250,
            'write_key' => 'wk_live_SECRET_1234',
            'regulations_token' => 'rt_SECRET_5678',
            'workspace' => 'acme',
            'user_key' => 'email',
        ],
        'search' => [
            'driver' => 'elasticsearch',
            'events' => ['Order*'],
            'index' => 'tracked-events',
            'connection' => 'analytics',
        ],
        'audit' => [
            'driver' => 'log',
            'channel' => 'stack',
        ],
    ]);
});

it('registers Spotlight transports with Impex', function (): void {
    $transports = app(TransportManager::class);

    expect($transports->driver('segment'))->toBeInstanceOf(SegmentTransport::class)
        ->and($transports->driver('elasticsearch'))->toBeInstanceOf(ElasticsearchTransport::class)
        ->and($transports->driver('log'))->toBeInstanceOf(LogTransport::class);
});

it('resolves each destination as an outbound Impex channel with its driver as transport', function (string $name, string $transport): void {
    $channel = Impex::channels()->get('spotlight.'.$name);

    expect($channel->direction)->toBe(Direction::Outbound)
        ->and($channel->transport)->toBe($transport)
        ->and(Impex::transports()->has($channel->transport))->toBeTrue();
})->with([
    'segment' => ['segment', 'segment'],
    'elasticsearch' => ['search', 'elasticsearch'],
    'log' => ['audit', 'log'],
]);

it('takes the channel body policy from delivery.body_policy', function (): void {
    expect(Impex::channels()->get('spotlight.segment')->bodyPolicy)->toBe(BodyPolicy::Failures);

    $destinations = (array) config('spotlight.destinations');
    Destinations::configure([]);
    config()->set('spotlight.delivery.body_policy', 'none');
    Destinations::configure($destinations);

    expect(Impex::channels()->get('spotlight.segment')->bodyPolicy)->toBe(BodyPolicy::None);
});

it('puts secret driver keys in credentials and the rest in options', function (): void {
    $segment = Impex::channels()->get('spotlight.segment');
    $search = Impex::channels()->get('spotlight.search');
    $audit = Impex::channels()->get('spotlight.audit');

    expect($segment->credentials)->toBe(['write_key' => 'wk_live_SECRET_1234', 'regulations_token' => 'rt_SECRET_5678'])
        ->and($segment->options)->toBe(['workspace' => 'acme', 'user_key' => 'email'])
        ->and($search->options)->toBe(['index' => 'tracked-events', 'connection' => 'analytics'])
        ->and($search->credentials)->toBe([])
        ->and($audit->options)->toBe(['channel' => 'stack']);
});

it('never shows a secret in the channel description Impex serves', function (): void {
    $described = (string) json_encode(Impex::channels()->get('spotlight.segment')->describe());

    expect($described)->not->toContain('wk_live_SECRET_1234')
        ->and($described)->not->toContain('rt_SECRET_5678')
        ->and($described)->not->toContain('write_key')
        ->and($described)->toContain('acme');
});

it('merges the channels into impex.channels, so config:cache keeps them', function (): void {
    $channels = (array) config('impex.channels');

    expect(array_keys($channels))->toContain('spotlight.segment', 'spotlight.search', 'spotlight.audit')
        ->and($channels['spotlight.segment']['transport'] ?? null)->toBe('segment')
        ->and($channels['spotlight.segment']['direction'] ?? null)->toBe('outbound');
});

it('leaves a channel of the same name the host defines in impex.channels alone', function (): void {
    config()->set('impex.channels', [
        'spotlight.segment' => ['direction' => 'outbound', 'transport' => 'http', 'options' => ['url' => 'https://proxy.test/segment']],
    ]);

    Destinations::configure((array) config('spotlight.destinations'));

    $channel = Impex::channels()->get('spotlight.segment');

    expect($channel->transport)->toBe('http')
        ->and($channel->option('url'))->toBe('https://proxy.test/segment')
        ->and(Impex::channels()->get('spotlight.search')->transport)->toBe('elasticsearch');
});

it('lets a channel of the same name stored in Impex override the configured one', function (): void {
    ChannelModel::query()->create([
        'name' => 'spotlight.search',
        'direction' => Direction::Outbound,
        'transport' => 'log',
        'status' => ChannelStatus::Active,
        'options' => ['channel' => 'single'],
        'body_policy' => BodyPolicy::All,
    ]);
    Impex::channels()->flush();

    $channel = Impex::channels()->get('spotlight.search');

    expect($channel->transport)->toBe('log')
        ->and($channel->isStored())->toBeTrue()
        ->and($channel->option('channel'))->toBe('single');
});

it('lists the configured destinations with their filter, schedule and page size', function (): void {
    $registry = app(DestinationRegistry::class);

    expect($registry->names())->toBe(['segment', 'search', 'audit'])
        ->and($registry->channel('search'))->toBe('spotlight.search')
        ->and($registry->driver('search'))->toBe('elasticsearch')
        ->and($registry->filter('search')->matches('Order Completed'))->toBeTrue()
        ->and($registry->filter('search')->matches('Product Viewed'))->toBeFalse()
        ->and($registry->filter('audit')->everything)->toBeTrue()
        ->and($registry->schedule('segment'))->toBe('*/5 * * * *')
        ->and($registry->schedule('search'))->toBe('* * * * *')
        ->and($registry->batchSize('segment'))->toBe(250)
        ->and($registry->batchSize('search'))->toBe(100);
});

it('is one registry for the process', function (): void {
    expect(app(DestinationRegistry::class))->toBe(app(DestinationRegistry::class));
});

it('serves the destinations contract another domain depends on from the same registry', function (): void {
    expect(app(DestinationsContract::class))->toBe(app(DestinationRegistry::class))
        ->and(app(DestinationsContract::class)->names())->toBe(['segment', 'search', 'audit'])
        ->and(app(DestinationsContract::class)->channel('search'))->toBe('spotlight.search');
});
