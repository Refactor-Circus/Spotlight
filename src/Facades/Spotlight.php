<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \RefactorCircus\Spotlight\Spotlight
 */
class Spotlight extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\Spotlight\Spotlight::class;
    }
}
