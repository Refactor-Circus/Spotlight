<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Testing\SpotlightFake;

/*
 * The README (criteria 2, 9, 29, 31, 35 and 38) and the CHANGELOG: every
 * topic a host needs has a heading or phrase, every config section is
 * mentioned, and the code samples for `Trackable` and `Spotlight::track()`
 * use classes and methods that exist.
 */

function spotlightDoc(string $path): string
{
    $contents = file_get_contents(dirname(__DIR__, 2).'/'.$path);

    expect($contents)->toBeString();

    return (string) $contents;
}

/**
 * The README's fenced code blocks in the given language.
 *
 * @return list<string>
 */
function spotlightReadmeBlocks(string $language): array
{
    preg_match_all('/```'.preg_quote($language, '/').'\n(.*?)```/s', spotlightDoc('README.md'), $blocks);

    return array_values($blocks[1]);
}

/**
 * The top-level keys of the package config.
 *
 * @return list<string>
 */
function spotlightConfigKeys(): array
{
    return array_keys(require dirname(__DIR__, 2).'/config/spotlight.php');
}

it('mentions every top-level config key in the README', function (string $key): void {
    expect(spotlightDoc('README.md'))->toContain('`spotlight.'.$key);
})->with(spotlightConfigKeys());

it('documents every top-level config key in a banner comment', function (string $key): void {
    preg_match_all('/\/\*\s*\n\s*\|-{10,}\n(.*?)\*\//s', spotlightDoc('config/spotlight.php'), $banners);

    $named = array_filter($banners[1], fn (string $banner): bool => preg_match('/\b'.preg_quote($key, '/').'\b/i', $banner) === 1);

    expect($named)->not->toBeEmpty();
})->with(spotlightConfigKeys());

it('documents each topic of criterion 38 in the README', function (array $phrases): void {
    $readme = spotlightDoc('README.md');

    foreach ($phrases as $phrase) {
        expect($readme)->toContain($phrase);
    }
})->with([
    'install, with Impex\'s scheduler and sweep' => [[
        '## Installation',
        'composer require refactor-circus/spotlight',
        'php artisan migrate',
        'php artisan schedule:run',
        'impex:tick',
        'Without the scheduler, nothing is ever delivered',
        'queue:work',
    ]],
    'signed-in-only tracking' => [[
        '## Signed-in users only',
        'Guests are never tracked',
    ]],
    'opting in with Trackable and TracksEvent' => [[
        '## Tracking your own events',
        'implements ActionFinishedEvent, Trackable',
        'use TracksEvent;',
        'TrackedEventName::OrderCompleted',
        'Spotlight::track(',
    ]],
    'the config events map, with Polycart examples' => [[
        '## Tracking other packages\' events',
        'RefactorCircus\Polycart\Domains\Cart\Events\CartCreatedActionEvent',
        'RefactorCircus\Polycart\Domains\CartLine\Events\LineAddedActionEvent',
        '\'as\' =>',
        '\'properties\' =>',
        'config:cache',
    ]],
    'destinations as Impex channels' => [[
        '## Destinations',
        '`spotlight.{name}`',
        '`impex.channels`',
        '`credentials`',
        '`options`',
        'write_key',
        'regulations_token',
    ]],
    'custom formatters and transports' => [[
        '### Custom destinations',
        'Spotlight::extend(',
        'Impex::transports()->extend(',
        'implements Destination',
        'UnknownDestinationException',
    ]],
    'the settle window and the ledger body policy' => [[
        '`spotlight.delivery.settle_seconds`',
        'settle window',
        '`spotlight.delivery.body_policy`',
        '`failures`',
        'ledger',
    ]],
    'replay, prune and forget' => [[
        '## Replay, prune and forget',
        'php artisan spotlight:replay',
        'php artisan spotlight:prune',
        'php artisan spotlight:forget',
        'Spotlight::forget(',
        'Events not yet delivered are pruned too',
    ]],
    'the client helper' => [[
        '## The client helper',
        '@refactor-circus/spotlight-client',
        'useTracking()',
        'message_id',
        '`spotlight.client.events`',
        'npm test',
        'npm run typecheck',
        'npm run build',
    ]],
    'privacy' => [[
        '## Privacy',
        'Redaction is by key only',
        '`spotlight.context.hash_ip`',
        'APP_KEY',
        'The raw session id is never stored',
        'Rotating `APP_KEY` changes every later session hash',
        '`spotlight.retention_days`',
        '`spotlight.limits.max_bytes`',
        'Neither `spotlight:forget` nor `spotlight:prune` edits Impex\'s ledger',
    ]],
]);

it('documents adding spotlight.correlate to the host\'s web and api groups (criterion 9)', function (): void {
    expect(spotlightDoc('README.md'))
        ->toContain('## Correlation ids')
        ->toContain('spotlight.correlate')
        ->toContain('X-Correlation-Id')
        ->toContain("appendToGroup('web', 'spotlight.correlate')")
        ->toContain("appendToGroup('api', 'spotlight.correlate')");
});

it('explains that context.source tells client events apart (criterion 31)', function (): void {
    expect(spotlightDoc('README.md'))
        ->toContain('`context.source`')
        ->toContain('tell them apart from server events of the same name');
});

it('documents the JSON API, its permissions and the MCP tools', function (): void {
    expect(spotlightDoc('README.md'))
        ->toContain('POST {prefix}/track')
        ->toContain('GET {prefix}/events')
        ->toContain('GET {prefix}/events/{event}')
        ->toContain('GET {prefix}/destinations')
        ->toContain('POST {prefix}/users/forget')
        ->toContain('spotlight.events.view')
        ->toContain('spotlight.destinations.view')
        ->toContain('spotlight.users.forget')
        ->toContain('list-spotlight-events-tool')
        ->toContain('track-spotlight-event-tool');
});

it('documents the history Keen serves and who may read it (criterion 41)', function (): void {
    expect(spotlightDoc('README.md'))
        ->toContain('GET {prefix}/history')
        ->toContain('spotlight.history.index')
        ->toContain('spotlight.audit.view')
        ->toContain('list-spotlight-history-tool')
        ->toContain('Keen audits replay, prune and forget')
        ->and(spotlightDoc('config/spotlight.php'))->toContain('spotlight.audit.view');
});

it('documents testing with the fake and each of its assertions', function (): void {
    expect(spotlightDoc('README.md'))
        ->toContain('## Testing')
        ->toContain('Spotlight::fake()')
        ->toContain('assertTracked(')
        ->toContain('assertNotTracked(')
        ->toContain('assertNothingTracked(')
        ->toContain('assertSentTo(');
});

it('has PHP samples for Trackable and Spotlight::track()', function (): void {
    $samples = array_filter(spotlightReadmeBlocks('php'), fn (string $block): bool => str_contains($block, 'Trackable') || str_contains($block, 'Spotlight::track('));

    expect($samples)->not->toBeEmpty()
        ->and(implode("\n", $samples))->toContain('implements ActionFinishedEvent, Trackable')
        ->toContain('Spotlight::track(');
});

it('imports only classes that exist in the samples for Trackable and Spotlight', function (): void {
    $missing = [];

    foreach (spotlightReadmeBlocks('php') as $block) {
        if (! str_contains($block, 'Trackable') && ! str_contains($block, 'Spotlight::')) {
            continue;
        }

        preg_match_all('/^use\s+([\w\\\\]+)(?:\s+as\s+\w+)?;/m', $block, $imports);

        foreach ($imports[1] as $class) {
            $exists = class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class);

            if (! $exists && ! str_starts_with($class, 'App\\')) {
                $missing[] = $class;
            }
        }
    }

    expect($missing)->toBe([]);
});

it('shows the checkout event exactly as the tested fixture declares it', function (): void {
    $fixture = spotlightDoc('tests/Fixtures/Tracking/Readme/CheckoutCompletedActionEvent.php');
    $body = substr($fixture, (int) strpos($fixture, 'final readonly class CheckoutCompletedActionEvent'));

    $sample = array_values(array_filter(spotlightReadmeBlocks('php'), fn (string $block): bool => str_contains($block, 'class CheckoutCompletedActionEvent')));

    expect($sample)->toHaveCount(1)
        ->and($sample[0])->toContain(trim($body));
});

it('calls only facade and fake methods that exist in the samples', function (): void {
    $php = implode("\n", spotlightReadmeBlocks('php'));

    preg_match_all('/Spotlight::(\w+)\(/', $php, $calls);
    preg_match_all('/\$fake->(\w+)\(/', $php, $assertions);
    preg_match_all('/@method\s+static\s+\S+\s+(\w+)\(/', (string) (new ReflectionClass(Spotlight::class))->getDocComment(), $documented);

    expect(array_diff(array_unique($calls[1]), $documented[1]))->toBe([])
        ->and(array_filter(array_unique($assertions[1]), fn (string $method): bool => ! method_exists(SpotlightFake::class, $method)))->toBe([]);
});

it('names only artisan commands that exist', function (): void {
    preg_match_all('/\bspotlight:([a-z-]+)/', spotlightDoc('README.md'), $commands);

    $registered = array_keys(Artisan::all());

    foreach (array_unique($commands[0]) as $command) {
        expect($registered)->toContain($command);
    }
});

it('has an unreleased section in the CHANGELOG that lists what v1 adds', function (): void {
    $changelog = spotlightDoc('CHANGELOG.md');
    $start = (int) strpos($changelog, '## [Unreleased]');

    expect(str_contains($changelog, '## [Unreleased]'))->toBeTrue();

    expect(substr($changelog, $start))
        ->toContain("### Added\n")
        ->toContain('Trackable')
        ->toContain('spotlight.events')
        ->toContain('Spotlight::track()')
        ->toContain('Spotlight::fake()')
        ->toContain('spotlight:replay')
        ->toContain('spotlight:prune')
        ->toContain('spotlight:forget')
        ->toContain('@refactor-circus/spotlight-client');
});
