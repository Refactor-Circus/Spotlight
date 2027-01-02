<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Tool;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\Tests\HistoryOffTestCase;
use RefactorCircus\Spotlight\Tests\PennantTestCase;
use RefactorCircus\Spotlight\Tests\TestCase;

// Unit stays framework-free (testing/test-layers).
uses(TestCase::class)->in('Feature');
uses(PennantTestCase::class)->in('Pennant');
uses(HistoryOffTestCase::class)->in('HistoryOff');

/**
 * The names of the history tools a fresh context of the server offers.
 *
 * @return list<string>
 */
function spotlightHistoryTools(SpotlightServer $server): array
{
    return $server->createContext()->tools()
        ->filter(fn (mixed $tool): bool => $tool instanceof Tool && str_contains($tool->name(), 'history'))
        ->map(fn (Tool $tool): string => $tool->name())
        ->values()
        ->all();
}
