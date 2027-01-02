<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;
use Laravel\Pennant\Feature;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\TrackedEventServiceProvider;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\AccountSuspendedActionEvent;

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

it('tracks the events a package names only for users its spotlight flag is on for', function (): void {
    config()->set('shop.spotlight', ['enabled' => true, 'events' => [AccountSuspendedActionEvent::class => 'Account Suspended']]);
    app(PackageRegistry::class)->register(
        Package::make('shop', 'RefactorCircus\\Spotlight\\Tests\\Fixtures\\Shop')
            ->feature('spotlight', config: 'spotlight.enabled', default: true),
    );
    app()->register(TrackedEventServiceProvider::class, force: true);
    [$off, $on] = [Capture::user(), Capture::user()];
    Feature::define('shop.spotlight', fn (mixed $user): bool => true);
    Feature::for($off)->deactivate('shop.spotlight');

    event(new AccountSuspendedActionEvent($on, $off));
    expect(Capture::rows())->toBe([]);

    event(new AccountSuspendedActionEvent($off, $on));
    expect(Capture::rows())->toHaveCount(1);
});
