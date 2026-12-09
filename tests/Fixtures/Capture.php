<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures;

use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\TrackedEventServiceProvider;
use RefactorCircus\Spotlight\Support\Tables;
use Workbench\App\Models\User;
use Workbench\Database\Factories\UserFactory;

/**
 * Shared setup for the capture tests.
 */
final class Capture
{
    /**
     * Register the fixture host packages with Keystone, as a host's packages
     * register themselves. Their events then belong to `shop` and
     * `polycart`, not to Spotlight, whose own events are never tracked.
     */
    public static function hostPackages(): void
    {
        $packages = app(PackageRegistry::class);

        foreach (['shop' => 'Shop', 'polycart' => 'Polycart'] as $key => $folder) {
            if (! $packages->has($key)) {
                $packages->register(Package::make($key, __NAMESPACE__.'\\'.$folder));
            }
        }
    }

    /**
     * Map event classes in `spotlight.events` and boot the TrackedEvent
     * domain again, as a host's published config is read when it boots.
     *
     * @param  array<class-string, mixed>  $events
     */
    public static function map(array $events): void
    {
        config()->set('spotlight.events', $events);

        app()->register(TrackedEventServiceProvider::class, force: true);
    }

    public static function user(): User
    {
        return UserFactory::new()->createOne();
    }

    /**
     * Every stored tracked event, oldest first.
     *
     * @return list<TrackedEventModel>
     */
    public static function rows(): array
    {
        return array_values(TrackedEventModel::query()->orderBy('id')->get()->all());
    }

    /**
     * The stored rows as the database holds them, to prove a value never
     * reached it in any column.
     */
    public static function raw(): string
    {
        return (string) json_encode(Tables::db()->table(Tables::name('tracked_events'))->get()->all());
    }
}
