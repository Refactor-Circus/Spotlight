<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use RefactorCircus\Keystone\Testing\ConfigShape;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\Destination\Policies\DestinationPolicy;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Policies\TrackedEventPolicy;

/*
 * config/spotlight.php (criterion 2): every key and its fresh-install
 * default, read from the file a host publishes rather than from the test
 * app's config, which the base TestCase adjusts.
 */

function spotlightConfigPath(): string
{
    return dirname(__DIR__, 2).'/config/spotlight.php';
}

/**
 * The config file as a host publishes it.
 *
 * @return array<string, mixed>
 */
function publishedSpotlightConfig(): array
{
    /** @var array<string, mixed> $config */
    $config = require spotlightConfigPath();

    return $config;
}

it('delivers to no destination and accepts no client events on a fresh install', function (): void {
    $config = publishedSpotlightConfig();

    expect($config['destinations'])->toBe([])
        ->and(data_get($config, 'client.events'))->toBe([]);
});

it('lists every section of criterion 2, with the suite\'s shared ones last', function (): void {
    expect(array_keys(publishedSpotlightConfig()))->toBe([
        'enabled',
        'tables',
        'database',
        'queue',
        'events',
        'ignore',
        'redact',
        'limits',
        'client',
        'context',
        'retention_days',
        'delivery',
        'destinations',
        'routes',
        'mcp',
        'audit',
        'keen',
        'authorization',
        'policies',
    ]);
});

it('defaults each key to its documented value', function (string $key, mixed $default): void {
    $config = publishedSpotlightConfig();

    expect(Arr::has($config, $key))->toBeTrue("[spotlight.{$key}] is missing.")
        ->and(data_get($config, $key))->toBe($default);
})->with([
    'enabled' => ['enabled', true],
    'tables.tracked_events' => ['tables.tracked_events', 'spotlight_tracked_events'],
    'tables.destination_cursors' => ['tables.destination_cursors', 'spotlight_destination_cursors'],
    'database.connection' => ['database.connection', null],
    'queue.connection' => ['queue.connection', null],
    'queue.queue' => ['queue.queue', null],
    'queue.sync' => ['queue.sync', false],
    'events' => ['events', []],
    'ignore' => ['ignore', []],
    'redact' => ['redact', []],
    'limits.max_bytes' => ['limits.max_bytes', 65536],
    'client.events' => ['client.events', []],
    'client.guards' => ['client.guards', ['api']],
    'client.max_properties' => ['client.max_properties', 50],
    'client.max_depth' => ['client.max_depth', 5],
    'client.max_bytes' => ['client.max_bytes', 32768],
    'client.rate_limit.attempts' => ['client.rate_limit.attempts', 60],
    'client.rate_limit.decay_seconds' => ['client.rate_limit.decay_seconds', 60],
    'context.hash_ip' => ['context.hash_ip', false],
    'retention_days' => ['retention_days', 365],
    'delivery.settle_seconds' => ['delivery.settle_seconds', 30],
    'delivery.max_per_run' => ['delivery.max_per_run', 50000],
    'delivery.tries' => ['delivery.tries', 5],
    'delivery.body_policy' => ['delivery.body_policy', 'failures'],
    'delivery.secret_keys' => ['delivery.secret_keys', []],
    'destinations' => ['destinations', []],
    'routes.enabled' => ['routes.enabled', true],
    'routes.prefix' => ['routes.prefix', 'api/spotlight'],
    'routes.middleware' => ['routes.middleware', ['api', 'auth:api']],
    'mcp.web.enabled' => ['mcp.web.enabled', true],
    'mcp.web.route' => ['mcp.web.route', 'mcp/spotlight'],
    'mcp.web.middleware' => ['mcp.web.middleware', ['api', 'auth:api']],
    'mcp.local.handle' => ['mcp.local.handle', 'spotlight'],
    'keen.history.routes' => ['keen.history.routes', true],
    'keen.history.mcp' => ['keen.history.mcp', true],
    'authorization.enabled' => ['authorization.enabled', true],
]);

it('maps each model to its bundled policy', function (): void {
    expect(publishedSpotlightConfig()['policies'])->toBe([
        TrackedEventModel::class => TrackedEventPolicy::class,
        DestinationCursorModel::class => DestinationPolicy::class,
    ]);
});

it('merges the defaults under the spotlight key', function (): void {
    expect(config('spotlight.limits.max_bytes'))->toBe(65536)
        ->and(config('spotlight.client.guards'))->toBe(['api'])
        ->and(config('spotlight.destinations'))->toBe([])
        ->and(config('spotlight.delivery.body_policy'))->toBe('failures');
});

it('follows the suite config pattern', function (): void {
    ConfigShape::assertFollowsSuitePattern('spotlight', spotlightConfigPath());
});

it('documents every section in a banner that names its key', function (): void {
    $source = (string) file_get_contents(spotlightConfigPath());

    preg_match_all('/\/\*\s*\n\s*\|-{10,}\n(.*?)\*\//s', $source, $banners, PREG_OFFSET_CAPTURE);
    preg_match_all("/^    '([a-z_]+)' =>/m", $source, $keys, PREG_OFFSET_CAPTURE);

    $undocumented = [];

    foreach ($keys[1] as [$key, $offset]) {
        $banner = null;

        foreach ($banners[1] as [$text, $start]) {
            if ($start < $offset) {
                $banner = $text;
            }
        }

        if ($banner === null || preg_match('/\b'.preg_quote($key, '/').'\b/i', $banner) !== 1) {
            $undocumented[] = $key;
        }
    }

    expect($keys[1])->toHaveCount(count(publishedSpotlightConfig()))
        ->and($undocumented)->toBe([]);
});

it('documents that destination secrets go in the Impex channel\'s credentials, never its options', function (): void {
    $source = (string) file_get_contents(spotlightConfigPath());
    $section = Str::of($source)->after('| Destinations')->before("'destinations' =>")->toString();

    expect($section)->toContain('credentials')
        ->and($section)->toContain('options')
        ->and($section)->toContain('write_key')
        ->and($section)->toContain('regulations_token');
});

it('documents delivery.secret_keys as routing extra destination keys to the credentials (D-030)', function (): void {
    $source = (string) file_get_contents(spotlightConfigPath());
    $banner = Str::of($source)->after('| Delivery')->before('*/')->toString();

    expect($banner)->toContain('secret_keys')
        ->and($banner)->toContain('credentials')
        ->and($banner)->toContain('Spotlight::extend()');
});

it('names the authentication middleware in each section that exposes routes', function (): void {
    $source = (string) file_get_contents(spotlightConfigPath());

    foreach (['| JSON API', '| MCP'] as $heading) {
        $banner = Str::of($source)->after($heading)->before('*/')->toString();

        expect($banner)->toContain('auth:api');
    }
});
