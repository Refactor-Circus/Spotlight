<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Spotlight's static API. Every public method of the entry point has a
 * matching `@method` line here.
 *
 * @see \RefactorCircus\Spotlight\Spotlight
 */
final class Spotlight extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\Spotlight\Spotlight::class;
    }
}
