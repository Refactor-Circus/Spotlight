<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Spotlight\Mcp\SpotlightServer;

it('registers no history route while spotlight.keen.history.routes is off', function (): void {
    expect(Route::getRoutes()->getByName('spotlight.history.index'))->toBeNull()
        ->and(Route::getRoutes()->getByName('spotlight.events.index'))->not->toBeNull();
});

it('offers no history tool while spotlight.keen.history.mcp is off', function (): void {
    expect(spotlightHistoryTools(new SpotlightServer(new FakeTransporter)))->toBe([]);
});
