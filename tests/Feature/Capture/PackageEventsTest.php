<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Services\EventCapture;
use RefactorCircus\Spotlight\Domains\TrackedEvent\TrackedEventServiceProvider;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\AccountSuspendedActionEvent;

/*
 * The events a package names in its own `{key}.spotlight.events` are tracked
 * while that package's `spotlight` feature is on, and the host's own map and
 * `ignore` win.
 */

/**
 * Register `shop` with a `spotlight` feature, naming the given events, and
 * boot the TrackedEvent domain again.
 *
 * @param  array<array-key, mixed>  $events
 */
function shopNames(array $events, bool $declares = true): void
{
    config()->set('shop.spotlight', ['enabled' => true, 'events' => $events]);

    $package = Package::make('shop', 'RefactorCircus\\Spotlight\\Tests\\Fixtures\\Shop');

    if ($declares) {
        $package->feature('spotlight', config: 'spotlight.enabled', default: true);
    }

    app(PackageRegistry::class)->register($package);
    app()->register(TrackedEventServiceProvider::class, force: true);
}

it('tracks an event a package names, for the actor and not the person acted on', function (): void {
    shopNames([AccountSuspendedActionEvent::class => 'Account Suspended']);
    [$subject, $actor] = [Capture::user(), Capture::user()];
    $this->actingAs($subject);

    event(new AccountSuspendedActionEvent($subject, $actor));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->event)->toBe('Account Suspended')
        ->and((string) $rows[0]->user_id)->toBe((string) $actor->getKey());
});

it('takes the signed-in user when the event names no actor', function (): void {
    shopNames([AccountSuspendedActionEvent::class => 'Account Suspended']);
    [$subject, $signedIn] = [Capture::user(), Capture::user()];

    event(new AccountSuspendedActionEvent($subject));
    expect(Capture::rows())->toBe([]);

    $this->actingAs($signedIn);
    event(new AccountSuspendedActionEvent($subject));

    expect(Capture::rows())->toHaveCount(1)
        ->and((string) Capture::rows()[0]->user_id)->toBe((string) $signedIn->getKey());
});

it('stores model keys, enums, numbers and booleans, and never text or arrays', function (): void {
    shopNames([AccountSuspendedActionEvent::class => 'Account Suspended']);
    [$subject, $actor] = [Capture::user(), Capture::user()];

    event(new AccountSuspendedActionEvent($subject, $actor));

    expect(Capture::rows()[0]->properties)->toEqualCanonicalizing([
        'user_id' => $subject->getKey(),
        'actor_id' => $actor->getKey(),
        'kind' => 'temporary',
        'days' => 7,
        'notify_owner' => true,
    ])->and(Capture::raw())->not->toContain('typed-by-a-person')->not->toContain('typed@example.com');
});

it('tracks nothing while the package switches Spotlight off', function (bool $declares): void {
    shopNames([AccountSuspendedActionEvent::class => 'Account Suspended'], $declares);
    config()->set('shop.spotlight.enabled', false);

    event(new AccountSuspendedActionEvent(Capture::user(), Capture::user()));
    expect(Capture::rows())->toBe([]);
})->with(['declared feature' => true, 'config only' => false]);

it('lets the host\'s own map win, and tracks the event once', function (): void {
    shopNames([AccountSuspendedActionEvent::class => 'Account Suspended']);
    Capture::map([AccountSuspendedActionEvent::class => 'Renamed By The Host']);

    event(new AccountSuspendedActionEvent(Capture::user(), Capture::user()));

    expect(Capture::rows())->toHaveCount(1)
        ->and(Capture::rows()[0]->event)->toBe('Renamed By The Host');
});

it('drops an event the host ignores', function (): void {
    shopNames([AccountSuspendedActionEvent::class => 'Account Suspended']);
    config()->set('spotlight.ignore', [AccountSuspendedActionEvent::class]);

    event(new AccountSuspendedActionEvent(Capture::user(), Capture::user()));

    expect(Capture::rows())->toBe([]);
});

it('listens once for each named class, and never for a wildcard', function (): void {
    shopNames([AccountSuspendedActionEvent::class => 'Account Suspended', 'App\\*' => 'Everything', 'Listed Without A Class']);
    app()->register(TrackedEventServiceProvider::class, force: true);

    $listeners = array_filter(
        (array) (Event::getRawListeners()[AccountSuspendedActionEvent::class] ?? []),
        fn (mixed $listener): bool => is_array($listener) && $listener[0] === EventCapture::class,
    );

    expect($listeners)->toHaveCount(1)
        ->and(array_keys(Event::getRawListeners()))->not->toContain('App\\*');
});

it('never breaks the action when a mapping is wrong', function (): void {
    shopNames([AccountSuspendedActionEvent::class => ['as' => 'Account Suspended', 'properties' => 'Not\\A\\Class']]);

    event(new AccountSuspendedActionEvent(Capture::user(), Capture::user()));
})->throwsNoExceptions();
