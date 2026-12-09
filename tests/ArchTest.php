<?php

declare(strict_types=1);

arch()->preset()->php();

arch()->preset()->security();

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
