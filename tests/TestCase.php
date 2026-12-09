<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Spotlight\SpotlightServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            SpotlightServiceProvider::class,
        ];
    }
}
