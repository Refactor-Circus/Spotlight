<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests;

/**
 * Spotlight with both of its Keen history flags off before it boots, as a
 * host that keeps Spotlight's history to itself configures it.
 */
abstract class HistoryOffTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('spotlight.keen.history.routes', false);
        $app['config']->set('spotlight.keen.history.mcp', false);
    }
}
