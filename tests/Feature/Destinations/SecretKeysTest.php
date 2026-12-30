<?php

declare(strict_types=1);

use RefactorCircus\Impex\Domains\Channel\Contracts\Transport;
use RefactorCircus\Impex\Domains\Channel\Data\ChannelConfig;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Impex\Domains\Channel\Data\TransportResult;
use RefactorCircus\Impex\Facades\Impex;
use RefactorCircus\Spotlight\Domains\Destination\Services\DestinationRegistry;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations\WebhookFormatter;

/*
 * Secret keys of custom drivers (D-030, criteria 2, 22 and 26): a key listed
 * in `spotlight.delivery.secret_keys`, or passed to Spotlight::extend() for
 * the driver, goes in the Impex channel's credentials beside the built-in
 * `write_key` and `regulations_token`, never in its options, which Impex's
 * describe(), API and MCP tools show.
 */

const SPOTLIGHT_API_KEY = 'ak_live_SECRET_9876';

/**
 * A transport that keeps the channel it was handed, as a host's own
 * transport reads its secrets from it.
 */
function secretKeysRecordingTransport(): Transport
{
    return new class implements Transport
    {
        public ?ChannelConfig $channel = null;

        public function endpoint(ChannelConfig $channel, OutboundMessage $message): string
        {
            return 'recorded';
        }

        public function send(ChannelConfig $channel, OutboundMessage $message): TransportResult
        {
            $this->channel = $channel;

            return TransportResult::sent();
        }
    };
}

/**
 * A webhook destination whose entry holds an `api_key`.
 *
 * @return array<string, mixed>
 */
function secretKeysWebhook(): array
{
    return ['hooks' => ['driver' => 'webhook', 'url' => 'https://hooks.test/spotlight', 'api_key' => SPOTLIGHT_API_KEY]];
}

it('routes a key listed in delivery.secret_keys to the channel credentials', function (): void {
    config()->set('spotlight.delivery.secret_keys', ['api_key']);
    Spotlight::extend('webhook', WebhookFormatter::class);

    Destinations::configure(secretKeysWebhook());

    $channel = Impex::channels()->get('spotlight.hooks');

    expect($channel->credentials)->toBe(['api_key' => SPOTLIGHT_API_KEY])
        ->and($channel->options)->toBe(['url' => 'https://hooks.test/spotlight']);
});

it('routes a key passed to extend() to the channel credentials', function (): void {
    Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);

    Destinations::configure(secretKeysWebhook());

    $channel = Impex::channels()->get('spotlight.hooks');

    expect($channel->credentials)->toBe(['api_key' => SPOTLIGHT_API_KEY])
        ->and($channel->options)->toBe(['url' => 'https://hooks.test/spotlight']);
});

it('re-routes a channel already merged when extend() names its secret keys after boot', function (): void {
    Destinations::configure(secretKeysWebhook());

    Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);

    $channel = Impex::channels()->get('spotlight.hooks');

    expect($channel->credentials)->toBe(['api_key' => SPOTLIGHT_API_KEY])
        ->and($channel->options)->toBe(['url' => 'https://hooks.test/spotlight'])
        ->and(((array) config('impex.channels'))['spotlight.hooks']['options'] ?? null)->toBe(['url' => 'https://hooks.test/spotlight']);
});

it('never shows a listed secret key in the channel description Impex serves', function (string $how): void {
    if ($how === 'config') {
        config()->set('spotlight.delivery.secret_keys', ['api_key']);
        Spotlight::extend('webhook', WebhookFormatter::class);
    } else {
        Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);
    }

    Destinations::configure(secretKeysWebhook());

    $described = (string) json_encode(Impex::channels()->get('spotlight.hooks')->describe());

    expect($described)->not->toContain(SPOTLIGHT_API_KEY)
        ->and($described)->not->toContain('api_key')
        ->and($described)->toContain('hooks.test');
})->with(['config', 'extend']);

it('keeps a listed secret key out of the formatter options', function (): void {
    Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);

    Destinations::configure(secretKeysWebhook());

    $formatter = app(DestinationRegistry::class)->resolve('hooks');

    expect($formatter instanceof WebhookFormatter ? $formatter->options : null)->toBe(['url' => 'https://hooks.test/spotlight']);
});

it('hands a listed secret key to the transport through the channel credentials', function (string $how): void {
    $transport = secretKeysRecordingTransport();
    Impex::transports()->extend('webhook', fn (): Transport => $transport);

    if ($how === 'config') {
        config()->set('spotlight.delivery.secret_keys', ['api_key']);
        Spotlight::extend('webhook', WebhookFormatter::class);
    } else {
        Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);
    }

    Destinations::configure(secretKeysWebhook());

    $message = Destinations::send('hooks', Destinations::events(1, ['event' => 'Cart Viewed']));
    $channel = property_exists($transport, 'channel') ? $transport->channel : null;

    expect($message->sent_at)->not->toBeNull()
        ->and($channel)->toBeInstanceOf(ChannelConfig::class)
        ->and($channel?->credentials)->toBe(['api_key' => SPOTLIGHT_API_KEY])
        ->and($channel?->options)->toBe(['url' => 'https://hooks.test/spotlight']);
})->with(['config', 'extend']);

it('keeps the extend() secret keys to destinations of that driver', function (): void {
    Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);

    Destinations::configure([
        ...secretKeysWebhook(),
        'audit' => ['driver' => 'log', 'channel' => 'stack', 'api_key' => 'not-a-secret-here'],
    ]);

    expect(Impex::channels()->get('spotlight.hooks')->credentials)->toBe(['api_key' => SPOTLIGHT_API_KEY])
        ->and(Impex::channels()->get('spotlight.audit')->options)->toBe(['channel' => 'stack', 'api_key' => 'not-a-secret-here'])
        ->and(Impex::channels()->get('spotlight.audit')->credentials)->toBe([]);
});

it('still routes the built-in write_key and regulations_token beside the listed keys', function (): void {
    config()->set('spotlight.delivery.secret_keys', ['api_key']);

    Destinations::configure([
        'segment' => [
            'driver' => 'segment',
            'write_key' => 'wk_live_SECRET_1234',
            'regulations_token' => 'rt_SECRET_5678',
            'workspace' => 'acme',
            'api_key' => SPOTLIGHT_API_KEY,
        ],
    ]);

    $channel = Impex::channels()->get('spotlight.segment');

    expect($channel->credentials)->toBe([
        'write_key' => 'wk_live_SECRET_1234',
        'regulations_token' => 'rt_SECRET_5678',
        'api_key' => SPOTLIGHT_API_KEY,
    ])->and($channel->options)->toBe(['workspace' => 'acme']);
});

it('never treats Spotlight\'s own destination keys as secrets', function (): void {
    config()->set('spotlight.delivery.secret_keys', ['driver', 'events', 'schedule', 'batch_size', '', 7]);

    Destinations::configure(['audit' => ['driver' => 'log', 'events' => ['*'], 'channel' => 'stack']]);

    $channel = Impex::channels()->get('spotlight.audit');

    expect($channel->transport)->toBe('log')
        ->and($channel->credentials)->toBe([])
        ->and($channel->options)->toBe(['channel' => 'stack'])
        ->and(app(DestinationRegistry::class)->filter('audit')->everything)->toBeTrue();
});

it('leaves a channel of the same name the host defines alone when extend() names secret keys', function (): void {
    config()->set('impex.channels', [
        'spotlight.hooks' => ['direction' => 'outbound', 'transport' => 'http', 'options' => ['url' => 'https://proxy.test/hooks']],
    ]);

    Destinations::configure(secretKeysWebhook());
    Spotlight::extend('webhook', WebhookFormatter::class, ['api_key']);

    $channel = Impex::channels()->get('spotlight.hooks');

    expect($channel->transport)->toBe('http')
        ->and($channel->option('url'))->toBe('https://proxy.test/hooks')
        ->and($channel->credentials)->toBe([]);
});
