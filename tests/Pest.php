<?php

declare(strict_types=1);

use Laravel\Mcp\Server\Tool;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;
use RefactorCircus\Spotlight\Tests\HistoryOffTestCase;
use RefactorCircus\Spotlight\Tests\TestCase;
use RefactorCircus\Standards\Pest\ArchPreset;

// Unit stays framework-free (testing/test-layers).
uses(TestCase::class)->in('Feature');
uses(HistoryOffTestCase::class)->in('HistoryOff');

ArchPreset::register();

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
