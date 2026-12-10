<?php

declare(strict_types=1);

/*
 * The TypeScript client, @refactor-circus/spotlight-client (criterion 35).
 *
 * Pest cannot run npm, so `npm run generate` stamps the client: it writes
 * the SHA-256 of openapi.json and of every generated and built file to
 * client/generated.sha256. These tests check the stamp against the
 * committed files, so a client left behind openapi.json, or a generated
 * file edited by hand, fails `composer test` without Node. The client's
 * behaviour is covered by its own Vitest tests (D-022).
 */

const SPOTLIGHT_CLIENT_REGENERATE = 'The TypeScript client is out of date: run `composer client:generate` and commit the result.';

/**
 * The package root.
 */
function spotlightRoot(): string
{
    return dirname(__DIR__, 2);
}

/**
 * A file of the client, as a string.
 */
function spotlightClientFile(string $path): string
{
    return (string) file_get_contents(spotlightRoot().'/client/'.$path);
}

/**
 * @return array<string, mixed>
 */
function spotlightClientManifest(): array
{
    /** @var array<string, mixed> $manifest */
    $manifest = json_decode(spotlightClientFile('package.json'), true, flags: JSON_THROW_ON_ERROR);

    return $manifest;
}

/**
 * The stamp, as path (from the package root) => SHA-256, in the
 * `sha256sum` format: `<hash>  <path>` per line.
 *
 * @return array<string, string>
 */
function spotlightClientStamp(): array
{
    $stamp = [];

    foreach (preg_split('/\R/', trim(spotlightClientFile('generated.sha256'))) ?: [] as $line) {
        [$hash, $path] = explode('  ', $line, 2) + [1 => ''];
        $stamp[$path] = $hash;
    }

    return $stamp;
}

/**
 * The SHA-256 of a file, with line endings normalized to LF as the stamp
 * hashes them, so a Windows checkout gives the same hash.
 */
function spotlightLfHash(string $path): string
{
    return hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents(spotlightRoot().'/'.$path)));
}

/**
 * Every file under a client folder, as paths from the package root.
 *
 * @return array<int, string>
 */
function spotlightClientFiles(string $folder): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(spotlightRoot().'/client/'.$folder, FilesystemIterator::SKIP_DOTS));

    /** @var SplFileInfo $file */
    foreach ($iterator as $file) {
        $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen(spotlightRoot()) + 1));
    }

    sort($files);

    return $files;
}

it('stamps the client with the committed openapi.json', function (): void {
    expect(spotlightClientStamp())->toHaveKey('openapi.json')
        ->and(spotlightClientStamp()['openapi.json'])->toBe(spotlightLfHash('openapi.json'), SPOTLIGHT_CLIENT_REGENERATE);
});

it('stamps every generated and built file of the client', function (): void {
    $stamped = array_keys(spotlightClientStamp());
    sort($stamped);

    $expected = ['openapi.json', ...spotlightClientFiles('src'), ...spotlightClientFiles('dist')];
    sort($expected);

    expect($stamped)->toBe($expected, SPOTLIGHT_CLIENT_REGENERATE);
});

it('matches a fresh generation from openapi.json, file by file', function (): void {
    foreach (spotlightClientStamp() as $path => $hash) {
        expect(spotlightLfHash($path))->toBe($hash, "{$path} differs from the generated client. ".SPOTLIGHT_CLIENT_REGENERATE);
    }
});

it('commits the generated schema, the built client and its tests', function (string $path): void {
    expect(spotlightRoot().'/client/'.$path)->toBeFile();
})->with([
    'src/schema.d.ts',
    'src/index.ts',
    'dist/index.js',
    'dist/index.d.ts',
    'tests/index.test.ts',
    'package-lock.json',
    'tsconfig.json',
    'generated.sha256',
]);

it('publishes the client as an esm package built into dist', function (): void {
    $manifest = spotlightClientManifest();

    expect($manifest['name'])->toBe('@refactor-circus/spotlight-client')
        ->and($manifest['version'])->toBe('3.0.0')
        ->and($manifest['type'])->toBe('module')
        ->and($manifest['types'])->toBe('./dist/index.d.ts')
        ->and($manifest['exports'])->toBe([
            '.' => [
                'types' => './dist/index.d.ts',
                'import' => './dist/index.js',
            ],
        ]);
});

it('depends on openapi-fetch only and pins its tools exactly', function (): void {
    $manifest = spotlightClientManifest();
    $devDependencies = (array) $manifest['devDependencies'];

    expect(array_keys((array) $manifest['dependencies']))->toBe(['openapi-fetch'])
        ->and($devDependencies)->toHaveKeys(['openapi-typescript', 'typescript', 'vitest']);

    foreach (['openapi-typescript', 'typescript', 'vitest'] as $package) {
        expect((string) $devDependencies[$package])->toMatch('/^\d+\.\d+\.\d+$/');
    }
});

it('generates from openapi.json, then builds, stamps, tests and type-checks', function (): void {
    $scripts = (array) spotlightClientManifest()['scripts'];

    expect($scripts)
        ->toHaveKey('generate', 'openapi-typescript ../openapi.json -o src/schema.d.ts --empty-objects-unknown && npm run build && node scripts/stamp.mjs')
        ->toHaveKey('build', 'tsc -p tsconfig.json')
        ->toHaveKey('test', 'vitest run')
        ->toHaveKey('typecheck', 'tsc -p tsconfig.test.json');
});

it('types free-form objects as unknown values, not never', function (): void {
    expect(spotlightClientFile('src/schema.d.ts'))
        ->toContain('StoreTrackedEventRequest')
        ->not->toMatch('/^\s+(properties|context|destinations)\??: Record<string, never>;/m');
});

it('exports track, useTracking and the typed client', function (string $file): void {
    expect(spotlightClientFile($file))
        ->toMatch('/export (declare )?(async )?function track\(/')
        ->toMatch('/export (declare )?function useTracking\(/')
        ->toMatch('/export (declare )?function createSpotlightClient\(/')
        ->toMatch('/export type SpotlightClient\b/')
        ->toMatch('/export type TrackedEvent\b/')
        ->toMatch('/export type \{[^}]*\bpaths\b[^}]*\}/')
        ->toMatch('/export type \{[^}]*\bcomponents\b[^}]*\}/');
})->with(['src/index.ts', 'dist/index.d.ts']);

it('takes an event, optional properties and an optional message id in track()', function (): void {
    expect(spotlightClientFile('src/index.ts'))
        ->toMatch('/export async function track\(\s*event: string,\s*properties\?: [^,]+,\s*messageId\?: string/');
});

it('posts to the track route', function (): void {
    expect(spotlightClientFile('src/index.ts'))->toContain("POST('/track'");
});

it('ignores the client node_modules', function (): void {
    $ignored = array_map(trim(...), file(spotlightRoot().'/.gitignore') ?: []);

    expect($ignored)->toContain('/client/node_modules');
});
