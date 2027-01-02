<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;
use Laravel\Pennant\Feature;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;

it('defines a flag for each of its features', function (): void {
    expect(Feature::defined())->toContain('spotlight.api', 'spotlight.mcp', 'spotlight.history.api', 'spotlight.history.mcp', 'spotlight.cortex', 'spotlight.tracking');
});

it('stores nothing while the tracking flag is off', function (): void {
    $user = Capture::user();
    $this->actingAs($user);
    Feature::for(null)->deactivate('spotlight.tracking');

    expect(Spotlight::track('Product Viewed', [], $user))->toBeNull()
        ->and(Capture::rows())->toBe([]);

    Feature::for(null)->activate('spotlight.tracking');
    Spotlight::track('Product Viewed', [], $user);

    expect(Capture::rows())->toHaveCount(1);
});

it('drops the event, and reports it, when the flag store fails', function (): void {
    Exceptions::fake();
    config()->set('pennant.default', 'missing');
    $user = Capture::user();

    expect(Spotlight::track('Product Viewed', [], $user))->toBeNull();
    Exceptions::assertReportedCount(1);
});
