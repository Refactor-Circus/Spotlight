<?php

declare(strict_types=1);

/**
 * @return array<string, mixed>
 */
function composerManifest(): array
{
    /** @var array<string, mixed> $manifest */
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    return $manifest;
}

/**
 * The tests workflow, as YAML text with LF line endings.
 */
function testsWorkflow(): string
{
    return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/tests.yml'));
}

/**
 * The body of one job in the tests workflow, as YAML text.
 */
function workflowJob(string $job): string
{
    if (preg_match('/^  '.preg_quote($job, '/').':\n(.*?)(?=^  \S|\z)/ms', testsWorkflow(), $match) !== 1) {
        return '';
    }

    return $match[1];
}

it('requires php, laravel and passport at keen\'s constraints, the v3 suite and stretch', function (): void {
    expect((array) composerManifest()['require'])->toEqual([
        'php' => '^8.5',
        'laravel/framework' => '^13.46',
        'laravel/passport' => '^13.12',
        'refactor-circus/impex' => '^3.0',
        'refactor-circus/keen' => '^4.0',
        'refactor-circus/keystone' => '^3.0.1',
        'refactor-circus/stretch' => '^1.0',
    ]);
});

it('pins keystone and impex to their v3 releases and keen to v4, never a dev branch (D-031)', function (string $package, string $major): void {
    $constraint = (string) ((array) composerManifest()['require'])[$package];

    expect($constraint)->toStartWith('^'.$major.'.')
        ->not->toContain('dev-');
})->with([['refactor-circus/keystone', '3'], ['refactor-circus/keen', '4'], ['refactor-circus/impex', '3']]);

it('suggests nothing', function (): void {
    expect(composerManifest())->not->toHaveKey('suggest');
});

it('sources every suite package from its vcs repository', function (): void {
    expect((array) composerManifest()['repositories'])->toEqual([
        ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Impex.git'],
        ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Keen.git'],
        ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Keystone.git'],
        ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Ringside.git'],
        ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Standards.git'],
        ['type' => 'vcs', 'url' => 'https://github.com/Refactor-Circus/Stretch.git'],
    ]);
});

it('installs sibling checkouts with keen\'s local scripts', function (): void {
    $scripts = (array) composerManifest()['scripts'];

    expect(array_values((array) $scripts['local:install']))->toBe([
        '@php bin/composer-local.php',
        '@putenv COMPOSER=composer.local.json',
        '@composer install',
    ])->and(array_values((array) $scripts['local:update']))->toBe([
        '@php bin/composer-local.php',
        '@putenv COMPOSER=composer.local.json',
        '@composer update',
    ])->and(dirname(__DIR__, 2).'/bin/composer-local.php')->toBeFile();
});

it('runs analysis, the linter, type coverage and pest in composer test', function (): void {
    $scripts = (array) composerManifest()['scripts'];

    expect(array_values((array) $scripts['test']))->toBe(['@analyse', '@lint:check', '@test:types', '@test:unit'])
        ->and(array_values((array) $scripts['test:unit']))->toBe(['vendor/bin/pest --parallel'])
        ->and(array_values((array) $scripts['lint']))->toBe(['vendor/bin/pint --parallel'])
        ->and(array_values((array) $scripts['lint:check']))->toBe(['vendor/bin/pint --parallel --test'])
        ->and(array_values((array) $scripts['analyse']))->toBe(['vendor/bin/phpstan analyse']);
});

it('takes ringside and the shared standards as dev dependencies', function (): void {
    expect((array) composerManifest()['require-dev'])
        ->toHaveKey('refactor-circus/ringside', 'dev-main')
        ->toHaveKey('refactor-circus/standards', 'dev-main')
        ->not->toHaveKey('refactor-circus/keen')
        ->not->toHaveKey('refactor-circus/guardian');
});

it('never requires guardian, which would pull SSO in', function (): void {
    expect((array) composerManifest()['require'])->not->toHaveKey('refactor-circus/guardian');
});

it('registers the provider and the Spotlight facade with laravel', function (): void {
    expect((array) ((array) composerManifest()['extra'])['laravel'])->toBe([
        'providers' => ['RefactorCircus\\Spotlight\\SpotlightServiceProvider'],
        'aliases' => ['Spotlight' => 'RefactorCircus\\Spotlight\\Facades\\Spotlight'],
    ]);
});

it('checks ring master and the client package in ci', function (): void {
    expect(workflowJob('tests'))->toContain('vendor/bin/ringside check');

    $client = workflowJob('client');

    expect($client)->not->toBe('', 'The tests workflow has no `client` job.')
        ->toContain('working-directory: client')
        ->toContain('actions/setup-node');

    // Install, test, type-check and build, in that order.
    $steps = array_map(fn (string $command): int|false => strpos($client, 'run: '.$command."\n"), ['npm ci', 'npm test', 'npm run typecheck', 'npm run build']);
    $ordered = $steps;
    sort($ordered);

    expect($steps)->each->toBeInt()
        ->and($steps)->toBe($ordered);
});
