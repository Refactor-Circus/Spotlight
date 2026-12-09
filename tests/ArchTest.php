<?php

declare(strict_types=1);

use RefactorCircus\Keystone\Testing\Arch;
use RefactorCircus\Spotlight\Support\Tables;

const SPOTLIGHT_DOMAINS = __DIR__.'/../src/Domains';

arch()->preset()->php();

// The preset scans every `RefactorCircus\` namespace, so it reaches Stretch's
// query cache trait, which hashes a cache key with sha1 (not a secret).
arch()->preset()->security()->ignoring('RefactorCircus\Stretch\Domains\Query\Concerns\IsCacheable');

arch()->preset()->refactorCircus();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('RefactorCircus\Spotlight')
    ->toUseStrictTypes();

arch('nothing uses Keen or Guardian, which Spotlight does not require')
    ->expect('RefactorCircus\Spotlight')
    ->not->toUse(['RefactorCircus\Keen', 'RefactorCircus\Guardian']);

arch('nothing uses Scramble, which only the workbench configures')
    ->expect('RefactorCircus\Spotlight')
    ->not->toUse('Dedoc\Scramble');

arch('every model fires an event for every lifecycle hook')
    ->expect(fn (): array => Arch::modelEventGaps(Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Models')))
    ->toBeEmpty();

arch('every model has a policy in spotlight.policies')
    ->expect(fn (): array => Arch::modelsWithoutPolicies(
        Arch::domainClasses('RefactorCircus\\Spotlight', SPOTLIGHT_DOMAINS, 'Models'),
        (require __DIR__.'/../config/spotlight.php')['policies'],
    ))
    ->toBeEmpty();

arch('tables are named through Tables, never as literals')
    ->expect(fn (): array => Arch::literalTableNames(
        [...array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php') && ! str_ends_with($path, 'Support/Tables.php'),
        )), ...(array) glob(__DIR__.'/../database/migrations/*.php')],
        array_values(Tables::DEFAULTS),
    ))
    ->toBeEmpty();
