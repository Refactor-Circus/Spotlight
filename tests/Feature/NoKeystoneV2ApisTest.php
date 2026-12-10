<?php

declare(strict_types=1);

/*
 * Spotlight builds on Keystone 3 (criterion 39, D-031): nothing in its code,
 * tests, config, docs or Boost skill names an API Keystone 3 removed. The
 * audit seams moved to Keen, the history route and tool are Keen's, and
 * Cortex wires itself.
 */

/**
 * Names Keystone 2.x offered and 3.0 dropped or moved to Keen.
 *
 * @return list<string>
 */
function spotlightKeystoneV2Apis(): array
{
    return [
        'Keystone\\Audit\\',
        'Keystone\\Cortex\\',
        'Keystone\\Contracts\\UnauditedActionEvent',
        'Keystone\\Http\\Controllers\\HistoryController',
        'Keystone\\Http\\Requests\\ListHistoryRequest',
        'Keystone\\Mcp\\Requests\\ListHistoryMcpRequest',
        'Keystone\\Mcp\\Tools\\ListHistoryTool',
        'CortexIntegration',
        'withoutHistory(',
        'registerCortex(',
        'loadHistoryRoutes(',
        // Package methods; Keen's facade (`Keen::authorizeHistory()`) is the
        // v3 home of the same calls.
        '->authorizeHistory(',
        '->decidesHistory(',
        '->allowsHistory(',
        '->audits(',
    ];
}

/**
 * Every file of the package's code, tests, config, docs and Boost skill,
 * relative to its root, this test excepted.
 *
 * @return list<string>
 */
function spotlightKeystoneV2ScannedFiles(): array
{
    $root = dirname(__DIR__, 2);
    $files = ['AGENTS.md', 'CHANGELOG.md', 'README.md'];

    foreach (['src', 'config', 'database', 'tests', 'workbench', 'resources'] as $directory) {
        if (! is_dir($root.'/'.$directory)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getRealPath() !== __FILE__) {
                $files[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
    }

    sort($files);

    return $files;
}

it('scans the package code, tests, config, docs and Boost skill', function (): void {
    expect(spotlightKeystoneV2ScannedFiles())
        ->toContain('README.md')
        ->toContain('CHANGELOG.md')
        ->toContain('src/SpotlightServiceProvider.php')
        ->toContain('config/spotlight.php')
        ->toContain('tests/Feature/AuditInterfacesTest.php')
        ->toContain('resources/boost/skills/spotlight-development/SKILL.md')
        ->not->toContain('tests/Feature/NoKeystoneV2ApisTest.php');
});

it('names no Keystone 2.x api', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (spotlightKeystoneV2ScannedFiles() as $file) {
        $contents = (string) file_get_contents($root.'/'.$file);

        foreach (spotlightKeystoneV2Apis() as $api) {
            if (str_contains($contents, $api)) {
                $offenders[] = $file.': '.$api;
            }
        }
    }

    expect($offenders)->toBe([]);
});
